{{--
    Shared template head-asset chain (engine slice R1).

    Single source of truth for the Base-stack CSS cascade, so the Base master,
    the Big master (once it joins the stack, R12) and the Live-Edit layout-preview
    injector (previewTemplateAssetTags, R1) all emit the SAME ordered chain. This
    removes the "three divergent copies of the CSS chain" drift (report B14).

    Cascade order (later wins), matching the target in §4.2 of the migration plan:
      1. mw-framework.css          shared framework (vendors Bootstrap 5 + tokens)
      2. base.css                  parent structural CSS (font + touch targets)
      3. base default design-vars  parent default :root {--mw-*}
      4. child design-vars.css     child token overrides        (if present)
      5. child identity CSS        css/template.css || css/base.css  (R5, if present)
      6. saved scheme <style>      per-template `template_css` option   (user)
      7. saved --mw-* <style>      design-picker `mw-template-<dir>` opts (user, R11)
      (8. live_edit.css            emitted later by meta_tags_footer()  (user))

    R11: the saved --mw-* block now emits LAST (after the child token + identity
    layers) so a value the user saved through the design picker wins over the
    child template's defaults — previously it printed before the child tokens and
    was silently overridden.

    All is_file() probes are @-suppressed on purpose: under a SaaS tenant
    open_basedir a public path may be a symlink whose target resolves outside the
    allowed roots; a bare is_file() would raise an ErrorException that fatals the
    whole page. @is_file() makes such a path read as "absent" (link skipped, page
    still renders); the <link href> is an HTTP URL Apache serves regardless.
    See memory: saas-php-open-basedir-hardening.
--}}
@php
    // ---- Resolve the active (possibly child) template whose design to load. ----
    // The Base master resolves this once (so it can also build the <body> scope
    // class) and shares $mwActiveTpl* with this partial. When this partial is used
    // standalone (e.g. the Live-Edit layout-preview injector, R1), it resolves here:
    // prefer the CURRENT PAGE's own active_site_template so per-page designs load
    // their own CSS even when the global current_template differs; fall back to the
    // globally selected current_template, then template_name().
    if (!isset($mwActiveTplLower)) {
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
    }
    $mwIsChild = ($mwActiveTplLower !== '' && $mwActiveTplLower !== 'base');

    // ---- Child token file (its own design-styles/design-vars.css). ----
    $mwChildVarsRel  = 'templates/' . $mwActiveTplLower . '/design-styles/design-vars.css';
    $mwChildVarsFile = function_exists('public_path') ? public_path($mwChildVarsRel) : '';

    // ---- Child identity CSS (R5): prefer css/template.css, fall back to css/base.css.
    //      template.css ends the name collision with Base's own structural base.css
    //      and the master/preview disagreement over which file is the child identity.
    $mwChildIdentityRel  = '';
    if ($mwIsChild && function_exists('public_path')) {
        $mwTplCssRel  = 'templates/' . $mwActiveTplLower . '/css/template.css';
        $mwBaseCssRel = 'templates/' . $mwActiveTplLower . '/css/base.css';
        if (@is_file(public_path($mwTplCssRel))) {
            $mwChildIdentityRel = $mwTplCssRel;
        } elseif (@is_file(public_path($mwBaseCssRel))) {
            $mwChildIdentityRel = $mwBaseCssRel;
        }
    }

    // ---- Saved colour scheme (per-template `template_css` option). DB-backed, so
    //      it always reflects the latest Live-Edit colour-editor edits. ----
    $mwSchemeCss = '';
    if (function_exists('get_option') && $mwIsChild) {
        $mwSchemeCss = (string) get_option('template_css', 'template_' . $mwActiveTpl);
    }

    // ---- Saved design-picker --mw-* values (`mw-template-<dir>` option group). ----
    $mwSavedVars = [];
    try {
        $mwTplDir = app()->template_manager->get_config()['dir_name'] ?? null;
        if ($mwTplDir) {
            $mwSaved = get_options(['option_group' => 'mw-template-' . $mwTplDir]) ?: [];
            foreach ($mwSaved as $mwOpt) {
                $k = $mwOpt['option_key'] ?? '';
                $v = $mwOpt['option_value'] ?? '';
                if (strpos($k, '--mw') === 0 && $v !== '' && $v !== null) {
                    $mwSavedVars[$k] = $v;
                }
            }
        }
    } catch (\Throwable $e) {
        $mwSavedVars = [];
    }
@endphp

{{-- 1. Shared Microweber CSS Framework — STANDALONE: vendors Bootstrap 5
     (grid + reboot) and every semantic, token-driven component. Base depends on
     nothing from the Big or Bootstrap templates. --}}
<link rel="stylesheet" href="{{ asset('packages/microweber-css-framework-bootstrap/css/mw-framework.css') }}">

{{-- 2. Small parent structural CSS (template font + touch-target safety). --}}
<link rel="stylesheet" href="{{ asset('templates/base/css/base.css') }}">

{{-- 3. Parent default design tokens (design-vars LAYER): :root {--mw-*} defaults,
     after the framework (brand tokens win over framework defaults) and before the
     child tokens + saved scheme + identity CSS (so those override). --}}
<link rel="stylesheet" href="{{ asset('templates/base/design-styles/design-vars.css') }}" id="mw-template-design-vars-defaults" type="text/css" media="all">

@if ($mwIsChild && $mwChildVarsFile && @is_file($mwChildVarsFile))
    {{-- 4. Child template token overrides — its identity design-vars.css. --}}
    <link rel="stylesheet" href="{{ asset($mwChildVarsRel) }}" id="mw-template-design-vars-child" type="text/css" media="all">
@endif

@if ($mwChildIdentityRel !== '')
    {{-- 5. Child identity CSS (css/template.css, falling back to css/base.css). --}}
    <link rel="stylesheet" href="{{ asset($mwChildIdentityRel) }}" id="mw-template-design" type="text/css" media="all">
@endif

@if (trim($mwSchemeCss) !== '')
    {{-- 6. Saved colour scheme — same `template_css` option the Live-Edit colour
         editor writes, so it carries the latest edits. --}}
    <style id="mw-template-design-vars" type="text/css">{!! $mwSchemeCss !!}</style>
@endif

@if (!empty($mwSavedVars))
    {{-- 7. Saved design-picker --mw-* values (R11: emitted LAST so the user's saved
         scheme wins over the child template's defaults). --}}
    <style id="mw-template-saved-design">
        :root {
            @foreach ($mwSavedVars as $mwK => $mwV)
                {{ preg_replace('/[^a-z0-9\-]/i', '', $mwK) }}: {{ preg_replace('/[;{}<>]/', '', $mwV) }};
            @endforeach
        }
    </style>
@endif
