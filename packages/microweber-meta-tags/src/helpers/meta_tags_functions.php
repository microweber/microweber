<?php

if (!function_exists('mw_seo_option')) {
    /**
     * Resolve an SEO / analytics / webmaster `website` option with an env
     * fallback. The admin-saved option wins; when it is empty, the value from
     * config('microweber.seo.<key>') (env-backed, see config/microweber.php) is
     * used. Keeps analytics + verification configurable from BOTH the admin and
     * the environment (deploy / SaaS) without duplicating the DB value per site.
     *
     * @param string $key   the website option key, e.g. 'google-analytics-id'
     * @param string $group the option group (defaults to 'website')
     * @return mixed the option value, the env fallback, or false when neither is set
     */
    function mw_seo_option($key, $group = 'website')
    {
        $value = get_option($key, $group);
        if ($value === false || $value === null || $value === '') {
            $fallback = config('microweber.seo.' . $key);
            if ($fallback !== null && $fallback !== '') {
                return $fallback;
            }
        }
        return $value;
    }
}

if (!function_exists('meta_tags_head')) {
    function meta_tags_head(): string
    {
        return \MicroweberPackages\MetaTags\Facades\FrontendMetaTags::getHeadMetaTags();
    }
}

if (!function_exists('meta_tags_head_add')) {
    function meta_tags_head_add($src): string
    {
        return template_head($src);
    }
}

if (!function_exists('meta_tags_footer')) {
    function meta_tags_footer(): string
    {
        return \MicroweberPackages\MetaTags\Facades\FrontendMetaTags::getFooterMetaTags();
    }
}

if (!function_exists('meta_tags_footer_add')) {
    function meta_tags_footer_add($src): string
    {
        return template_foot($src);
    }
}

/**
 * @deprecated Use meta_tags_head() instead.
 * @see meta_tags_head()
 */
if (!function_exists('mw_header_scripts')) {
    function mw_header_scripts(): string
    {
        return meta_tags_head();
    }
}

/**
 * @deprecated Use footer_meta_tags() instead.
 * @see footer_meta_tags()
 */
if (!function_exists('mw_footer_scripts')) {
    function mw_footer_scripts(): string
    {
        return meta_tags_footer();
    }
}

/**
 * @deprecated
 */
if (!function_exists('mw_admin_header_scripts')) {
    function mw_admin_header_scripts(): string
    {
        return \MicroweberPackages\MetaTags\Facades\AdminMetaTags::getHeadMetaTags();
    }
}

/**
 * @deprecated
 */
if (!function_exists('mw_admin_footer_scripts')) {
    function mw_admin_footer_scripts(): string
    {
        return \MicroweberPackages\MetaTags\Facades\AdminMetaTags::getFooterMetaTags();
    }
}

/** Set a request-scoped flag indicating this request needs jQuery loaded eagerly. */
if (!function_exists('mw_require_jquery')) {
    function mw_require_jquery(): void
    {
        try {
            app()->instance('mw.requires_jquery', true);
        } catch (\Throwable $e) {
            // Bootstrapped too early — no-op.
        }
    }
}

/**
 * @deprecated , pls use fimanent hooks
 */
if (!function_exists('admin_head')) {
    function admin_head($script_src)
    {
        return app()->template_manager->admin_head($script_src);
    }
}


if (!function_exists('template_head')) {
    function template_head($script_src)
    {
        return app()->template_manager->head($script_src);
    }
}

if (!function_exists('template_foot')) {
    function template_foot($script_src)
    {
        return app()->template_manager->foot($script_src);
    }
}

/**
 * @internal
 */
if (!function_exists('template_headers_src')) {
    function template_headers_src()
    {
        return app()->template_manager->head(true);
    }
}

