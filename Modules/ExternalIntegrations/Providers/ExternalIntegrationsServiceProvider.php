<?php

namespace Modules\ExternalIntegrations\Providers;

use MicroweberPackages\FilamentRegistry\Facades\FilamentRegistry;
use MicroweberPackages\LaravelModules\Providers\BaseModuleServiceProvider;
use Modules\ExternalIntegrations\Filament\Pages\AdminExternalIntegrationsPage;
use Modules\ExternalIntegrations\Support\IntegrationsHeadRenderer;

class ExternalIntegrationsServiceProvider extends BaseModuleServiceProvider
{
    protected string $moduleName = 'ExternalIntegrations';
    protected string $moduleNameLower = 'external_integrations';

    public function register(): void
    {
        parent::register();

        // Register the Filament settings page.
        FilamentRegistry::registerPage(AdminExternalIntegrationsPage::class);

        FilamentRegistry::registerGlobalSearchEntry(
            'External Integrations',
            '/admin/settings/external-integrations',
            ['clarity', 'microsoft clarity', 'tawk.to', 'tawk', 'live chat', 'hotjar',
             'tiktok pixel', 'linkedin insight', 'integrations', 'pixel', 'tracking',
             'custom head code', 'third party scripts'],
            'Settings',
            ['Section' => 'Website Settings'],
        );

        // Inject the configured integration snippets into the public <head>.
        event_bind('site_header', function () {
            try {
                return (new IntegrationsHeadRenderer())->render();
            } catch (\Throwable $e) {
                return '';
            }
        });
    }
}
