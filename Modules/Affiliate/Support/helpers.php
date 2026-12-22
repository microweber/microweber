<?php

use Modules\Affiliate\Services\AffiliateManager;

if (! function_exists('affiliate_link')) {
    /**
     * The shareable referral link for a user (defaults to the current user).
     * e.g. https://example.com/?affiliate=42
     */
    function affiliate_link($userId = null): string
    {
        return app(AffiliateManager::class)->linkFor($userId);
    }
}

if (! function_exists('affiliate_referrer_id')) {
    /**
     * The referrer id captured for the current visitor (cookie/session), or null.
     */
    function affiliate_referrer_id(): ?int
    {
        return app(AffiliateManager::class)->capturedReferrerId();
    }
}
