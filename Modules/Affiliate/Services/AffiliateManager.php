<?php

namespace Modules\Affiliate\Services;

use Illuminate\Support\Facades\Cookie;
use MicroweberPackages\User\Models\User;
use Modules\Affiliate\Models\AffiliateReferral;

/**
 * Central logic for referral capture, link building and attribution. Kept out
 * of the middleware/listener/pages so they stay thin and so the rules live in
 * one place.
 */
class AffiliateManager
{
    public function cookieName(): string
    {
        return (string) config('modules.affiliate.cookie_name', 'mw_affiliate');
    }

    public function cookieMinutes(): int
    {
        return (int) config('modules.affiliate.cookie_minutes', 60 * 24 * 30);
    }

    public function queryKeys(): array
    {
        return (array) config('modules.affiliate.query_keys', ['affiliate', 'ref']);
    }

    public function sessionKey(): string
    {
        return 'affiliate_referrer_id';
    }

    /**
     * The shareable referral link for a user (defaults to the current user).
     */
    public function linkFor($userId = null): string
    {
        $userId = $userId ?: (function_exists('user_id') ? user_id() : null);
        $base = function_exists('site_url') ? site_url() : url('/');

        if (! $userId) {
            return $base;
        }

        $sep = str_contains($base, '?') ? '&' : '?';

        return rtrim($base, '/') . '/' . $sep . 'affiliate=' . (int) $userId;
    }

    /**
     * Read the referrer id a request carries in its query string (first key wins).
     */
    public function referrerIdFromRequest($request): ?int
    {
        foreach ($this->queryKeys() as $key) {
            $value = $request->query($key);
            if ($value !== null && ctype_digit((string) $value) && (int) $value > 0) {
                return (int) $value;
            }
        }

        return null;
    }

    /**
     * The referrer id captured for the current visitor (session first, then cookie).
     */
    public function capturedReferrerId(): ?int
    {
        if (function_exists('session') && session()->has($this->sessionKey())) {
            $v = (int) session($this->sessionKey());
            if ($v > 0) {
                return $v;
            }
        }

        $cookie = request()?->cookie($this->cookieName());
        if ($cookie !== null && ctype_digit((string) $cookie) && (int) $cookie > 0) {
            return (int) $cookie;
        }

        return null;
    }

    /**
     * Remember a referrer for this visitor. Honours the first/last attribution
     * setting: under 'first' an existing captured referrer is never overwritten.
     */
    public function remember(int $referrerId): void
    {
        if ($referrerId <= 0) {
            return;
        }

        $attribution = config('modules.affiliate.attribution', 'first');
        if ($attribution === 'first' && $this->capturedReferrerId() !== null) {
            return;
        }

        if (function_exists('session')) {
            session([$this->sessionKey() => $referrerId]);
        }

        Cookie::queue($this->cookieName(), (string) $referrerId, $this->cookieMinutes());
    }

    /**
     * Forget the captured referrer (after a successful attribution).
     */
    public function forget(): void
    {
        if (function_exists('session')) {
            session()->forget($this->sessionKey());
        }
        Cookie::queue(Cookie::forget($this->cookieName()));
    }

    /**
     * Attribute a freshly-registered user to their captured referrer, if any.
     * Guards against self-referral, unknown referrers and double attribution.
     *
     * @return AffiliateReferral|null the created row, or null if not attributed
     */
    public function attribute(int $referredUserId, ?int $referrerId = null, ?string $landingUrl = null, ?string $source = null): ?AffiliateReferral
    {
        $referrerId = $referrerId ?? $this->capturedReferrerId();

        if (! $referrerId || $referrerId === $referredUserId) {
            return null;
        }

        // Referrer must be a real user.
        if (! User::whereKey($referrerId)->exists()) {
            return null;
        }

        // One attribution per referred user (the unique index also enforces this).
        if (AffiliateReferral::where('referred_user_id', $referredUserId)->exists()) {
            return null;
        }

        $referral = AffiliateReferral::create([
            'affiliate_user_id' => $referrerId,
            'referred_user_id' => $referredUserId,
            'landing_url' => $landingUrl,
            'source' => $source,
        ]);

        $this->forget();

        return $referral;
    }

    /**
     * Count how many of the given user ids are paying subscribers. Guarded so the
     * module works even if the Billing module is absent.
     */
    public function paidUserIds(array $userIds): array
    {
        $userIds = array_values(array_filter(array_map('intval', $userIds)));
        if (empty($userIds)) {
            return [];
        }

        $subscriptionModel = \Modules\Billing\Models\Subscription::class;
        if (! class_exists($subscriptionModel)) {
            return [];
        }

        try {
            return $subscriptionModel::query()
                ->whereIn('user_id', $userIds)
                ->where(function ($q) {
                    $q->whereNull('ends_at')->orWhere('ends_at', '>', now());
                })
                ->when(\Illuminate\Support\Facades\Schema::hasColumn('subscriptions', 'stripe_status'), function ($q) {
                    $q->where(function ($q2) {
                        $q2->whereNull('stripe_status')
                            ->orWhereNotIn('stripe_status', ['canceled', 'incomplete_expired', 'unpaid']);
                    });
                })
                ->pluck('user_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }
}
