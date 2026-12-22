<?php

namespace Modules\Affiliate\Listeners;

use Illuminate\Auth\Events\Registered;
use Modules\Affiliate\Services\AffiliateManager;

/**
 * When a new user registers, attribute them to the referrer captured for this
 * visitor (if any). Fires on Laravel's standard Registered event.
 */
class LogAffiliateReferral
{
    public function __construct(protected AffiliateManager $affiliate)
    {
    }

    public function handle(Registered $event): void
    {
        $user = $event->user;
        if (! $user || ! $user->getKey()) {
            return;
        }

        $source = null;
        foreach ($this->affiliate->queryKeys() as $key) {
            if (request()?->has($key)) {
                $source = $key;
                break;
            }
        }

        $this->affiliate->attribute(
            referredUserId: (int) $user->getKey(),
            landingUrl: request()?->fullUrl(),
            source: $source,
        );
    }
}
