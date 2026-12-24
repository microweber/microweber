<?php

namespace Modules\ExternalIntegrations\Filament\Pages;

use Filament\Schemas\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;
use MicroweberPackages\Admin\Filament\Pages\Abstract\AdminSettingsPage;

class AdminExternalIntegrationsPage extends AdminSettingsPage
{
    protected static string | \UnitEnum | null $navigationGroup = 'Website Settings';

    protected string $view = 'modules.settings::filament.admin.pages.settings-form';

    protected static ?string $title = 'External Integrations';

    protected static string $description = 'Connect third-party services (Microsoft Clarity, tawk.to, Hotjar, TikTok, LinkedIn) and add custom head code.';

    protected static ?string $slug = 'settings/external-integrations';

    protected static ?int $navigationSort = 1000;

    public function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make('External Integrations')
                    ->view('mw-filament::sections.section')
                    ->description('Paste the IDs from each service to load its tracking / chat snippet on your public site. Each value can also be set from the environment (see config/microweber.php → seo). Leave a field empty to disable it.')
                    ->schema([

                        TextInput::make('options.website.ms-clarity-id')
                            ->label('Microsoft Clarity project ID')
                            ->live()
                            ->helperText(function () {
                                return new HtmlString('<small class="text-muted d-block mb-2">From your Clarity project URL <code>clarity.microsoft.com/projects/view/&lt;ID&gt;</code>, or the <code>clarity("script", &lt;ID&gt;)</code> snippet.</small>');
                            })
                            ->placeholder('e.g. abcd1234ef'),

                        TextInput::make('options.website.tawkto-id')
                            ->label('tawk.to embed ID')
                            ->live()
                            ->helperText(function () {
                                return new HtmlString('<small class="text-muted d-block mb-2">The path after <code>embed.tawk.to/</code> &mdash; both parts: <code>&lt;propertyId&gt;/&lt;widgetId&gt;</code>.</small>');
                            })
                            ->placeholder('e.g. 599594841b1bed47ceb0520f/1bno6opk1'),

                        TextInput::make('options.website.hotjar-id')
                            ->label('Hotjar Site ID')
                            ->live()
                            ->helperText(function () {
                                return new HtmlString('<small class="text-muted d-block mb-2">The numeric <code>hjid</code> from your Hotjar tracking code.</small>');
                            })
                            ->placeholder('e.g. 3163332'),

                        TextInput::make('options.website.tiktok-pixel-id')
                            ->label('TikTok Pixel ID')
                            ->live()
                            ->placeholder('e.g. C1AB2CD3EF4GH5'),

                        TextInput::make('options.website.linkedin-partner-id')
                            ->label('LinkedIn Insight Partner ID')
                            ->live()
                            ->placeholder('e.g. 1234567'),

                        Textarea::make('options.website.external-custom-head-code')
                            ->label('Custom head code')
                            ->rows(5)
                            ->live()
                            ->helperText(function () {
                                return new HtmlString('<small class="text-muted d-block mb-2">Raw HTML/JS injected into the &lt;head&gt; of every public page. Use for any pixel or verification snippet not covered above. Trusted input &mdash; added as-is.</small>');
                            })
                            ->placeholder('<!-- e.g. a verification meta tag or a pixel snippet -->'),

                    ]),
            ]);
    }
}
