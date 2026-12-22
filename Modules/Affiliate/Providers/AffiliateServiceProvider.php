<?php

namespace Modules\Affiliate\Providers;

use MicroweberPackages\FilamentRegistry\Facades\FilamentRegistry;
use MicroweberPackages\LaravelModules\Providers\BaseModuleServiceProvider;
use Modules\Affiliate\Filament\Admin\Resources\AffiliateReferralResource;
use Modules\Affiliate\Filament\Customer\Pages\AffiliateDashboard;
use Modules\Affiliate\Http\Middleware\CaptureAffiliateReferrer;
use Modules\Affiliate\Services\AffiliateManager;

class AffiliateServiceProvider extends BaseModuleServiceProvider
{
    protected string $moduleName = 'Affiliate';

    protected string $moduleNameLower = 'affiliate';

    public function register(): void
    {
        parent::register();

        $this->registerTranslations();
        $this->registerConfig();
        $this->registerViews();
        $this->loadMigrationsFrom(module_path($this->moduleName, 'database/migrations'));

        $this->app->singleton(AffiliateManager::class, fn () => new AffiliateManager());

        // Admin: a read-only log of every attributed referral.
        FilamentRegistry::registerResource(AffiliateReferralResource::class);

        // Customer "use part": the affiliate's own dashboard (profile panel).
        FilamentRegistry::registerPage(AffiliateDashboard::class, 'profile', 'profile');

        FilamentRegistry::registerGlobalSearchEntry(
            'Affiliate Referrals',
            '/admin/affiliate-referrals',
            ['affiliate', 'referral', 'referrals', 'refer a friend', 'partner program', 'affiliate program'],
            'Users',
            ['Section' => 'Users'],
        );
    }

    public function boot(): void
    {
        parent::boot();

        // Capture ?affiliate=<id> on every front-end (web) request.
        $this->app['router']->pushMiddlewareToGroup('web', CaptureAffiliateReferrer::class);
    }
}
