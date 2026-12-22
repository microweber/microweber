<?php

namespace Modules\Affiliate\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Affiliate\Services\AffiliateManager;

/**
 * On any front-end request, if the URL carries ?affiliate=<id> (or ?ref=<id>),
 * remember that referrer for this visitor so a later registration can be
 * attributed to them. Added to the `web` group in the service provider.
 */
class CaptureAffiliateReferrer
{
    public function __construct(protected AffiliateManager $affiliate)
    {
    }

    public function handle(Request $request, Closure $next)
    {
        $referrerId = $this->affiliate->referrerIdFromRequest($request);
        if ($referrerId) {
            $this->affiliate->remember($referrerId);
        }

        return $next($request);
    }
}
