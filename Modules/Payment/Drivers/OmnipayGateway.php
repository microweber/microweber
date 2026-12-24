<?php

namespace Modules\Payment\Drivers;

use Filament\Forms;
use Illuminate\Support\Str;
use Omnipay\Omnipay;

/**
 * Generic, reusable driver for any redirect-style Omnipay gateway.
 *
 * Most Omnipay gateways follow the same purchase() -> redirect -> completePurchase()
 * flow that the bespoke Mollie driver implements. Rather than hand-write a class per
 * gateway, this driver is parameterised with the Omnipay short-name and builds its
 * admin settings form automatically from the gateway's own getDefaultParameters().
 *
 * Register one in PaymentServiceProvider, e.g.:
 *   $pm->extend('przelewy24', fn () => new OmnipayGateway('Przelewy24', 'Przelewy24',
 *       ['PLN', 'EUR'], 'modules/payment/img/przelewy24.png'));
 *
 * NOTE: only redirect-style gateways (those whose purchase() returns a redirect and
 * that support completePurchase()) are a safe fit here. Direct/card gateways such as
 * Authorize.Net AIM collect card data and need a dedicated, PCI-aware card-form
 * driver — do not register those through this class.
 */
class OmnipayGateway extends AbstractPaymentMethod
{
    public string $provider;

    /** Omnipay short-name passed to Omnipay::create() (e.g. 'Przelewy24'). */
    protected string $gatewayName;

    /** Human label shown in the provider picker and as the default Name. */
    protected string $titleText;

    /** @var array<int, string> ISO currency codes this gateway accepts. */
    protected array $currencies;

    /** Public asset path for the logo, or null to use the generic Omnipay badge. */
    protected ?string $logoPath;

    /** Setting keys that must be masked in the admin form. */
    protected array $secretKeyHints = [
        'crc', 'secret', 'key', 'token', 'password', 'transactionkey', 'apikey', 'hash', 'signature',
    ];

    /**
     * Static extra params merged into every purchase() call for this gateway.
     * Used for gateway-specific switches the common flow doesn't cover, e.g.
     * MultiSafepay needs ['type' => 'redirect'] to choose its hosted page.
     *
     * @var array<string, mixed>
     */
    protected array $extraPurchaseParams;

    /**
     * Extra admin settings fields a gateway needs that are NOT in its Omnipay
     * getDefaultParameters() (e.g. SagePay Form's encryption password). Each:
     * ['name' => string, 'label' => string, 'secret' => bool]. The saved values
     * land in settings[] and are applied via the gateway's initialize().
     *
     * @var array<int, array<string, mixed>>
     */
    protected array $extraSettingsFields;

    public function __construct(
        string $gatewayName = 'Dummy',
        string $titleText = 'Payment Gateway',
        array $currencies = [],
        ?string $logoPath = null,
        array $extraPurchaseParams = [],
        array $extraSettingsFields = []
    ) {
        $this->gatewayName = $gatewayName;
        $this->titleText = $titleText;
        $this->currencies = $currencies;
        $this->logoPath = $logoPath;
        $this->extraPurchaseParams = $extraPurchaseParams;
        $this->extraSettingsFields = $extraSettingsFields;
        $this->provider = Str::slug($gatewayName, '_');
    }

    /**
     * Build an Omnipay billing "card" from the order data. Several redirect
     * gateways (SagePay, Przelewy24, …) require a card object carrying the
     * customer's billing/contact details even though the shopper types the
     * actual card number on the gateway's own page. Gateways that don't need
     * it simply ignore the extra parameter.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function buildCard(array $data): array
    {
        $name = trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? ''));
        if ($name === '') {
            $name = $data['name'] ?? ($data['email'] ?? 'Customer');
        }

        // Delivery (shipping) details fall back to billing when the order has no
        // separate shipping address — some gateways (SagePay) require both.
        return array_filter([
            'firstName' => $data['first_name'] ?? null,
            'lastName' => $data['last_name'] ?? null,
            'name' => $name,
            'email' => $data['email'] ?? null,
            'billingAddress1' => $data['address'] ?? null,
            'billingCity' => $data['city'] ?? null,
            'billingState' => $data['state'] ?? null,
            'billingPostcode' => $data['zip'] ?? null,
            'billingCountry' => $data['country'] ?? null,
            'billingPhone' => $data['phone'] ?? null,
            'shippingFirstName' => $data['shipping_first_name'] ?? ($data['first_name'] ?? null),
            'shippingLastName' => $data['shipping_last_name'] ?? ($data['last_name'] ?? null),
            'shippingAddress1' => $data['shipping_address'] ?? ($data['address'] ?? null),
            'shippingCity' => $data['shipping_city'] ?? ($data['city'] ?? null),
            'shippingState' => $data['shipping_state'] ?? ($data['state'] ?? null),
            'shippingPostcode' => $data['shipping_zip'] ?? ($data['zip'] ?? null),
            'shippingCountry' => $data['shipping_country'] ?? ($data['country'] ?? null),
            'shippingPhone' => $data['shipping_phone'] ?? ($data['phone'] ?? null),
        ], fn ($v) => $v !== null && $v !== '');
    }

    public function title(): string
    {
        return $this->titleText;
    }

    public function logo(): string
    {
        // Return a real asset only when a logo was supplied; otherwise empty so the
        // provider list shows no broken 404 image for gateways without bundled art.
        return $this->logoPath ? asset($this->logoPath) : '';
    }

    public function supportedCurrencies(): array
    {
        return $this->currencies;
    }

    /**
     * Resolve the Omnipay gateway and apply the saved settings (if configured).
     */
    protected function makeGateway()
    {
        $gateway = Omnipay::create($this->gatewayName);

        $model = $this->getModel();
        if ($model && is_array($model->settings)) {
            // initialize() only consumes keys the gateway actually declares.
            $gateway->initialize($model->settings);
        }

        return $gateway;
    }

    /**
     * Build the admin settings form from the gateway's own default parameters, so a
     * newly-wired gateway exposes exactly the credentials it needs with no extra code.
     */
    public function getSettingsForm(): array
    {
        $fields = [];

        try {
            $params = Omnipay::create($this->gatewayName)->getDefaultParameters();
        } catch (\Throwable $e) {
            $params = [];
        }

        foreach ($params as $name => $default) {
            // Gateways expose enumerable params (e.g. card brands) as arrays — skip
            // those here; the common credential fields are the scalar ones.
            if (is_array($default)) {
                continue;
            }

            // Endpoint URLs are advanced/optional; keep the form focused on creds.
            if (Str::contains(Str::lower($name), 'endpoint')) {
                continue;
            }

            if (is_bool($default)) {
                $fields[] = Forms\Components\Toggle::make('settings.' . $name)
                    ->label(Str::headline($name))
                    ->default((bool) $default);

                continue;
            }

            $isSecret = Str::contains(Str::lower($name), $this->secretKeyHints);

            $field = Forms\Components\TextInput::make('settings.' . $name)
                ->label(Str::headline($name))
                ->required()
                ->helperText('From your ' . $this->titleText . ' account.');

            if ($isSecret) {
                $field->password()->revealable();
            }

            $fields[] = $field;
        }

        // Gateway-specific fields Omnipay doesn't expose as default parameters.
        foreach ($this->extraSettingsFields as $extra) {
            $field = Forms\Components\TextInput::make('settings.' . $extra['name'])
                ->label($extra['label'] ?? Str::headline($extra['name']))
                ->required($extra['required'] ?? true)
                ->helperText($extra['helperText'] ?? ('From your ' . $this->titleText . ' account.'));

            if ($extra['secret'] ?? false) {
                $field->password()->revealable();
            }

            $fields[] = $field;
        }

        return $fields;
    }

    public function getForm(): array
    {
        return [
            \Filament\Schemas\Components\Section::make()
                ->schema([
                    Forms\Components\Placeholder::make('')
                        ->content('You will be redirected to ' . $this->titleText . ' to complete your purchase.'),
                ]),
        ];
    }

    public function process($data = []): array
    {
        try {
            $model = $this->getModel();
            if (!$model || !$model->settings) {
                throw new \Exception($this->titleText . ' is not configured properly');
            }

            $gateway = $this->makeGateway();

            $reference = $data['order_reference_id'] ?? null;

            // Common redirect-purchase params. `card` carries billing/contact
            // details (not the PAN) for gateways that require it; `sessionId`
            // mirrors the transaction id for gateways that key on it (e.g.
            // Przelewy24). `extraPurchaseParams` adds gateway-specific switches.
            // Unknown keys are ignored by gateways that don't declare them.
            $purchase = array_merge([
                'amount' => $data['amount'],
                'currency' => $data['currency'] ?? ($this->currencies[0] ?? 'EUR'),
                'returnUrl' => $data['returnUrl'] ?? null,
                'cancelUrl' => $data['cancelUrl'] ?? null,
                'notifyUrl' => $data['notifyUrl'] ?? null,
                'transactionId' => $reference,
                'sessionId' => $reference,
                'description' => $data['description'] ?? 'Order Payment',
                'email' => $data['email'] ?? null,
                'card' => $this->buildCard($data),
            ], $this->extraPurchaseParams);

            $response = $gateway->purchase($purchase)->send();

            if ($response->isRedirect()) {
                return [
                    'success' => true,
                    'transactionId' => $response->getTransactionReference(),
                    'redirectUrl' => $response->getRedirectUrl(),
                    'providerResponse' => $response->getData(),
                ];
            }

            if ($response->isSuccessful()) {
                return [
                    'success' => true,
                    'transactionId' => $response->getTransactionReference(),
                    'status' => 'completed',
                    'providerResponse' => $response->getData(),
                ];
            }

            return [
                'success' => false,
                'message' => $response->getMessage() ?? 'Payment failed',
                'providerResponse' => $response->getData(),
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    public function verifyPayment(array $data): array
    {
        try {
            $model = $this->getModel();
            if (!$model || !$model->settings) {
                return [
                    'success' => false,
                    'message' => $this->titleText . ' is not configured properly',
                ];
            }

            $gateway = $this->makeGateway();
            $transactionReference = $data['order']['transaction_id'] ?? null;

            if (method_exists($gateway, 'completePurchase')) {
                $response = $gateway->completePurchase([
                    'amount' => $data['order']['amount'] ?? null,
                    'currency' => $data['order']['currency'] ?? null,
                    'transactionReference' => $transactionReference,
                ])->send();
            } elseif (method_exists($gateway, 'fetchTransaction')) {
                $response = $gateway->fetchTransaction([
                    'transactionReference' => $transactionReference,
                ])->send();
            } else {
                return [
                    'success' => false,
                    'message' => $this->titleText . ' does not support payment verification',
                ];
            }

            if ($response->isSuccessful()) {
                return [
                    'success' => true,
                    'transactionId' => $response->getTransactionReference() ?: $transactionReference,
                    'status' => 'completed',
                    'providerResponse' => $response->getData(),
                ];
            }

            return [
                'success' => false,
                'message' => $response->getMessage() ?? 'Payment verification failed',
                'providerResponse' => $response->getData(),
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }
}
