<?php

namespace Modules\Payment\Providers;

use Illuminate\Contracts\Container\Container;
use MicroweberPackages\FilamentRegistry\Facades\FilamentRegistry;
use MicroweberPackages\LaravelModules\Providers\BaseModuleServiceProvider;
use Modules\Payment\Filament\Admin\Resources\PaymentProviderResource;
use Modules\Payment\Filament\Admin\Resources\PaymentResource;
use Modules\Payment\Services\PaymentMethodManager;

class PaymentServiceProvider extends BaseModuleServiceProvider
{
    protected string $moduleName = 'Payment';

    protected string $moduleNameLower = 'payment';

    /**
     * Boot the application events.
     */
public function boot(): void
{
// Navigation items are registered via FilamentRegistry in register() method.
// Do not use Filament::serving() as it's deprecated in v5.

// Load webhook routes
$this->loadRoutesFrom(module_path($this->moduleName, 'routes/webhooks.php'));
}

    /**
     * Register the service provider.
     */
    public function register(): void
    {
        parent::register();

        $this->registerTranslations();
        $this->registerConfig();
        $this->registerViews();
        $this->loadMigrationsFrom(module_path($this->moduleName, 'database/migrations'));
        // $this->loadRoutesFrom(module_path($this->moduleName, 'routes/web.php'));

        /* @property PaymentMethodManager $payment_method_manager */
        $this->app->singleton('payment_method_manager', function ($app) {
            return new PaymentMethodManager($app->make(Container::class));
        });

        $this->app->resolving('payment_method_manager', function (PaymentMethodManager $paymentManager) {
            $paymentManager->extend('pay_on_delivery', function () {
                return new \Modules\Payment\Drivers\PayOnDelivery();
            });

            $paymentManager->extend('paypal', function () {
                return new \Modules\Payment\Drivers\PayPal();
            });

            $paymentManager->extend('stripe', function () {
                return new \Modules\Payment\Drivers\Stripe();
            });

            $paymentManager->extend('mollie', function () {
                return new \Modules\Payment\Drivers\Mollie();
            });

            // Redirect-style Omnipay gateways, wired through the generic
            // OmnipayGateway driver. Each builds its admin settings form from the
            // gateway's own default parameters, so no per-gateway form code is
            // needed. Only gateways whose purchase() redirects + that support
            // completePurchase() are registered here; direct/card + drop-in
            // gateways (Authorize.Net, Braintree) need a dedicated PCI-aware
            // driver and are intentionally NOT wired through this path.
            $omnipayGateways = [
                // key          => [Omnipay name,            Title,                       currencies,                                         extraPurchaseParams]
                'przelewy24'     => ['Przelewy24',            'Przelewy24',                ['PLN', 'EUR']],
                // SagePay "Form" is the hosted-redirect integration (Server is a
                // direct server-to-server flow needing full card data on our side).
                // Its Form Encryption Password isn't an Omnipay default param, so
                // we expose it as an extra settings field.
                'sagepay'        => ['SagePay\\Form',         'Opayo / SagePay',           ['GBP', 'EUR', 'USD'], [], [['name' => 'encryptionKey', 'label' => 'Form Encryption Password', 'secret' => true]]],
                'worldpay'       => ['WorldPay',              'WorldPay',                  ['GBP', 'EUR', 'USD', 'AUD']],
                'eway'           => ['Eway\\RapidShared',     'eWAY',                      ['AUD', 'NZD', 'GBP', 'EUR', 'USD', 'SGD', 'HKD']],
                // MultiSafepay's REST gateway needs type=redirect to pick its hosted page.
                'multisafepay'   => ['MultiSafepay\\Rest',    'MultiSafepay',              ['EUR', 'GBP', 'USD'], ['type' => 'redirect']],
                'payfast'        => ['PayFast',               'PayFast',                   ['ZAR']],
                'paymentexpress' => ['PaymentExpress\\PxPay', 'Windcave (PaymentExpress)', ['NZD', 'AUD', 'USD', 'GBP', 'EUR']],
            ];
            foreach ($omnipayGateways as $key => $cfg) {
                [$omnipayName, $title, $currencies] = $cfg;
                $extra = $cfg[3] ?? [];
                $extraFields = $cfg[4] ?? [];
                $paymentManager->extend($key, function () use ($omnipayName, $title, $currencies, $extra, $extraFields) {
                    return new \Modules\Payment\Drivers\OmnipayGateway($omnipayName, $title, $currencies, null, $extra, $extraFields);
                });
            }
        });


        // Payments live in the sidebar under the Shop group. Payment Providers
        // stays hidden from the sidebar and is surfaced only in the Shop
        // Settings section of the Settings page.
        FilamentRegistry::registerResource(PaymentProviderResource::class);
        FilamentRegistry::registerResource(PaymentResource::class);
        FilamentRegistry::registerResource(PaymentProviderResource::class, \Modules\Settings\Filament\Pages\Settings::class);

        FilamentRegistry::registerGlobalSearchEntry(
            'Payment Provider Settings', '/admin/payment-providers',
            ['payment', 'payment provider', 'payment gateway', 'paypal', 'stripe',
             'credit card', 'payment method', 'payment options', 'payment settings',
             'bank transfer', 'cash on delivery', 'cod'],
            'Shop Settings', ['Section' => 'Shop Settings'],
        );

        // Microweber::module(PaymentModule::class);
    }
}
