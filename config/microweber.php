<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Extra drop-in module / template roots
    |--------------------------------------------------------------------------
    |
    | Besides the primary Modules/ and Templates/ roots, Microweber also scans
    | these extra drop-in folders. Drop a module into ExtraModules/<Name>/ (with
    | a module.json) or a template into ExtraTemplates/<Name>/ (with a
    | config/config.php and module.json) and it is discovered and loadable
    | exactly like one living under Modules/ or Templates/.
    |
    | The folder names are configurable via env; only existing directories are
    | kept, so empty / missing folders are a complete no-op. These lists are the
    | single source of truth consumed by the site_templates() scanner; the
    | laravel-modules scanners read the same env keys in config/modules.php and
    | the templates package config.
    |
    */
    'extra_modules_paths' => array_values(array_filter([
        base_path(env('MW_EXTRA_MODULES_PATH', 'ExtraModules')),
        base_path(env('MW_EXTRA_MODULES_PATH_2', 'ExtraModules2')),
    ], 'is_dir')),

    'extra_templates_paths' => array_values(array_filter([
        base_path(env('MW_EXTRA_TEMPLATES_PATH', 'ExtraTemplates')),
        base_path(env('MW_EXTRA_TEMPLATES_PATH_2', 'ExtraTemplates2')),
    ], 'is_dir')),

    /*
    |--------------------------------------------------------------------------
    | Default Template
    |--------------------------------------------------------------------------
    |
    | This value specifies the default template to be installed.
    |
    */
    'install_default_template' => env('MW_INSTALL_DEFAULT_TEMPLATE', 'Bootstrap'),

    /*
    |--------------------------------------------------------------------------
    | Install Default Template Content
    |--------------------------------------------------------------------------
    |
    | This value determines whether to install the default template content.
    |
    */
    'install_default_template_content' => env('MW_INSTALL_DEFAULT_TEMPLATE_CONTENT', true),

    /*
    |--------------------------------------------------------------------------
    | Compile Assets
    |--------------------------------------------------------------------------
    |
    | This value determines whether to compile assets.
    |
    */
    'compile_assets' => env('MW_COMPILE_ASSETS', true),

    /*
    |--------------------------------------------------------------------------
    | Disable Models Cache
    |--------------------------------------------------------------------------
    |
    | This value determines whether to disable the model cache.
    |
    */
    'disable_model_cache' => env('MW_DISABLE_MODEL_CACHE', false),

    /*
    |--------------------------------------------------------------------------
    | Admin URL
    |--------------------------------------------------------------------------
    |
    | This value specifies the admin URL.
    |
    */
    'admin_url' => env('MW_ADMIN_URL', 'admin'),

    /*
    |--------------------------------------------------------------------------
    | Site Language
    |--------------------------------------------------------------------------
    |
    | This value specifies the site language.
    |
    */
    'site_lang' => env('MW_SITE_LANG', 'en'),

    /*
    |--------------------------------------------------------------------------
    | Is Installed
    |--------------------------------------------------------------------------
    |
    | This value checks if the site is installed.
    | After installation, this value will be set to true and saved in .env file.
    |
    */
    'is_installed' => env('MW_IS_INSTALLED', false),


    /*
    |--------------------------------------------------------------------------
    | Force HTTPS
    |--------------------------------------------------------------------------
    |
    | This value determines whether to force HTTPS.
    |
    */
    'force_https' => env('MW_FORCE_HTTPS', is_https()),

    /*
     * The ParserHelpers\LayoutProcessor pipeline (quote-aware TagLexer +
     * AttributeParser + ModuleIdAllocator + ContentProtector + ModuleRenderer +
     * edit-field loading + inherit resolution) is THE DEFAULT parser — validated
     * at parity (406/406 Big layouts, homepage + stress + nested-edit + inherited
     * pages, unit + integration + Dusk).
     *
     * To fall back to the legacy phpQuery parser, opt in with ANY of:
     *   - this config / env `MW_USE_LEGACY_PARSER=true`,
     *   - the admin option `use_legacy_parser` (group "website"),
     *   - the per-request override `?use_legacy_parser=1` (admin / app.debug only).
     */
    'use_legacy_parser' => env('MW_USE_LEGACY_PARSER', false),

    /*
    |--------------------------------------------------------------------------
    | SEO / Analytics / Webmaster verification (env fallback)
    |--------------------------------------------------------------------------
    |
    | Google Analytics, webmaster site-verification codes, the Facebook pixel
    | and server-side (Measurement Protocol) / enhanced-conversion settings are
    | configurable from the admin ("Website Settings → Google Analytics" and
    | "SEO") as `website` options. These env values are a FALLBACK: when the
    | corresponding admin option is empty, the env value is used instead. This
    | lets a deploy / SaaS tenant ship analytics + verification without writing
    | them into every site's DB. Resolve via mw_seo_option('<option-key>').
    | The array is keyed by the exact website option key.
    |
    */
    'seo' => [
        'google-analytics-id'                 => env('MW_GOOGLE_ANALYTICS_ID'),
        'google-site-verification-code'       => env('MW_GOOGLE_SITE_VERIFICATION'),
        'bing-site-verification-code'         => env('MW_BING_SITE_VERIFICATION'),
        'yandex-site-verification-code'       => env('MW_YANDEX_SITE_VERIFICATION'),
        'pinterest-site-verification-code'    => env('MW_PINTEREST_SITE_VERIFICATION'),
        'alexa-site-verification-code'        => env('MW_ALEXA_SITE_VERIFICATION'),
        'facebook-pixel-id'                   => env('MW_FACEBOOK_PIXEL_ID'),
        'google-measurement-enabled'          => env('MW_GOOGLE_MEASUREMENT_ENABLED'),
        'google-measurement-id'               => env('MW_GOOGLE_MEASUREMENT_ID'),
        'google-measurement-api-secret'       => env('MW_GOOGLE_MEASUREMENT_API_SECRET'),
        'google-enhanced-conversions-enabled' => env('MW_GOOGLE_ENHANCED_CONVERSIONS_ENABLED'),
        'google-enhanced-conversion-id'       => env('MW_GOOGLE_ENHANCED_CONVERSION_ID'),
        'google-enhanced-conversion-label'    => env('MW_GOOGLE_ENHANCED_CONVERSION_LABEL'),

        // External integrations (ExternalIntegrations module) — public client IDs.
        'ms-clarity-id'                       => env('MW_MS_CLARITY_ID'),
        'tawkto-id'                           => env('MW_TAWKTO_ID'),
        'hotjar-id'                           => env('MW_HOTJAR_ID'),
        'tiktok-pixel-id'                     => env('MW_TIKTOK_PIXEL_ID'),
        'linkedin-partner-id'                 => env('MW_LINKEDIN_PARTNER_ID'),
    ],

];
