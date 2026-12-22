<?php

namespace Modules\Affiliate\Providers;

use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Support\Providers\EventServiceProvider;
use Modules\Affiliate\Listeners\LogAffiliateReferral;

class AffiliateEventServiceProvider extends EventServiceProvider
{
    protected $listen = [
        Registered::class => [
            LogAffiliateReferral::class,
        ],
    ];
}
