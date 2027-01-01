<!DOCTYPE html>
<html {!! lang_attributes() !!}>

<head>
    <meta http-equiv="Content-Type" content="text/html;charset=UTF-8">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">

    {!! meta_tags_head() !!}

    @php
        // ---- Resolve the active (possibly child) template ONCE (engine slice R2). ----
        // Shared with the head-asset partial below AND the <body> scope class, so the
        // loaded child CSS and the body scope never disagree. Prefer the current page's
        // own active_site_template (per-page designs), then current_template, then
        // template_name().
        $mwActiveTpl = '';
        if (defined('CONTENT_ID') && CONTENT_ID) {
            try {
                $mwCurContent = app()->content_manager->get_by_id(CONTENT_ID);
                if (!empty($mwCurContent['active_site_template'])
                    && strtolower((string) $mwCurContent['active_site_template']) !== 'inherit') {
                    $mwActiveTpl = (string) $mwCurContent['active_site_template'];
                }
            } catch (\Throwable $mwE) {
                // ignore — fall through to the global option
            }
        }
        if ($mwActiveTpl === '' && function_exists('get_option')) {
            $mwActiveTpl = (string) (get_option('current_template', 'template') ?: '');
        }
        if ($mwActiveTpl === '' && function_exists('template_name')) {
            $mwActiveTpl = (string) template_name();
        }
        $mwActiveTplLower = strtolower($mwActiveTpl);

        // ---- Chrome + parent from the active template's config (slices R2 + R3). ----
        $mwTplCfg = [];
        try {
            $mwTplCfg = app()->template_manager->get_config() ?: [];
        } catch (\Throwable $mwE) {
            $mwTplCfg = [];
        }
        $mwParentLower  = strtolower((string) ($mwTplCfg['parent_template'] ?? ''));
        $mwLayout       = (array) ($mwTplCfg['layout'] ?? []);
        // R3: header/footer skin as child config, with today's hardcoded values as
        // the defaults so every template with no `layout` key renders unchanged.
        $mwHeaderSkin    = (string) ($mwLayout['header'] ?? 'menus/skin-1');
        $mwFooterSkin    = (string) ($mwLayout['footer'] ?? 'footers/skin-19');
        $mwHeaderEnabled = (bool) ($mwLayout['header_enabled'] ?? true);
        $mwFooterEnabled = (bool) ($mwLayout['footer_enabled'] ?? true);

        // R2: stable scope classes, ADDITIVE to helper_body_classes() (the legacy
        // capitalised folder-name class stays for back-compat). Children may scope to
        // the stable `body.mw-tpl-<slug>`.
        $mwScopeClasses = trim(
            ($mwActiveTplLower !== '' ? 'mw-tpl-' . preg_replace('/[^a-z0-9\-]/', '', $mwActiveTplLower) : '')
            . ($mwParentLower !== '' ? ' mw-parent-' . preg_replace('/[^a-z0-9\-]/', '', $mwParentLower) : '')
        );
    @endphp

    {{-- Template CSS cascade (framework → base → tokens → child identity → saved
         scheme/vars). Extracted to ONE shared partial (engine slice R1) so the Base
         master, the Big master and the Live-Edit layout-preview injector emit the
         identical ordered chain. See the partial for the full cascade + rationale. --}}
    @include('templates.base::layouts.partials.template-head')

    {{-- Icon fonts load as a single cached CSS <link> emitted by meta_tags_head()
         (IconFontsHeadTag, enabled via the `frontend` meta package), driven by the
         `icon_sets` key in this template's config/config.php. The old
         mw.iconLoader().addIconSet(...) block was removed: it fetched each set over
         an uncached AJAX request on every page. The picker (admin / Live Edit) still
         uses mw.iconLoader() to load its icon-name lists. --}}

    @yield('head')
</head>

<body class="{!! helper_body_classes() !!}{{ $mwScopeClasses !== '' ? ' ' . $mwScopeClasses : '' }}">

<a href="#main-content"
   class="visually-hidden-focusable position-absolute start-0 top-0 m-2 p-2 bg-primary text-white rounded shadow"
   style="z-index:2147483647;">{{ _e('Skip to main content', true) }}</a>

<div class="main mw-main">

    @if($mwHeaderEnabled && empty($disable_header))
    <div class="navigation-holder">
        {{-- R3: header skin comes from the active template's config `layout.header`
             (default menus/skin-1). A child may instead override the whole header with
             @section('header'). The language switcher lives in the header menu layout
             skins (e.g. menus/skin-9), NOT here — rendering it in master as well
             produced a duplicate switcher on templates whose header skin already has one. --}}
        @hasSection('header')
            @yield('header')
        @else
            <module type="layouts" template="{{ $mwHeaderSkin }}" template-filter="menus" id="header-layout"/>
        @endif
    </div>
    @endif

    <main id="main-content" tabindex="-1">
        @yield('content')
    </main>

    @if($mwFooterEnabled && empty($disable_footer))
        {{-- R3: footer skin from config `layout.footer` (default footers/skin-19),
             or a full override via @section('footer'). --}}
        @hasSection('footer')
            @yield('footer')
        @else
            <module type="layouts" template="{{ $mwFooterSkin }}" id="footer-layout" template-filter="footers" />
        @endif
    @endif

</div>

{{-- Frontend JS from our own framework (vendored Bootstrap 5 bundle: dropdowns,
     collapse, modal, …). Standalone — nothing loaded from Big/Bootstrap templates.
     Platform sliders/galleries come from the global frontend-assets bundle. --}}
<script src="{{ asset('packages/microweber-css-framework-bootstrap/js/mw-framework.js') }}"></script>

{!! meta_tags_footer() !!}

</body>
</html>