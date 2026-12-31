<!DOCTYPE html>
<html {!! lang_attributes() !!}>

<head>

    <meta http-equiv="Content-Type" content="text/html;charset=UTF-8">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">

    {!! meta_tags_head() !!}

    <link rel="stylesheet" href="{{ asset('templates/big/dist/build/app.css') }}">

    <link rel="stylesheet" href="{{ asset('templates/bootstrap/css/public-touch.css') }}">

{{--    @if(!lang_is_rtl())--}}
{{--        <link rel="stylesheet" href="{{ asset('templates/big/dist/build/app.css') }}">--}}
{{--    @else--}}
{{--        <link rel="stylesheet" href="{{ asset('templates/big/dist/build/app.css') }}">--}}

{{--        <link rel="stylesheet" href="{{ asset('templates/big/dist/build/app-rtl.css') }}">--}}
{{--    @endif--}}
    {{-- Icon fonts load as a single cached CSS <link> emitted by meta_tags_head()
         (IconFontsHeadTag, enabled via the `frontend` meta package), driven by the
         `icon_sets` key in this template's config/config.php. The old
         mw.iconLoader().addIconSet(...) block was removed: it fetched each set over
         an uncached AJAX request on every page. The picker (admin / Live Edit) still
         uses mw.iconLoader() to load its icon-name lists. --}}

    <?php // print get_template_stylesheet(); ?>

    @yield('head')
    <style>
        @media (max-width: 767.98px) {
            .navigation-holder .mw-big-header-logo {
                padding-left: 16px !important;
                padding-right: 16px !important;
            }
        }
    </style>

</head>

<body class="{!! helper_body_classes() !!}">
{{-- TICKET-D2 (audit-test reply 2026-05-06): WCAG 2.4.1 Bypass Blocks.
     First focusable element on every public Big page; jumps past the
     global header/menu straight to <main>. The anchor id MUST stay
     `#main-content` to match the Bootstrap theme — agent-test asked
     for uniformity across themes (no per-theme bikeshedding) so any
     future tooling / reviewer can rely on a single selector. --}}
<a href="#main-content"
   class="visually-hidden-focusable position-absolute start-0 top-0 m-2 p-2 bg-primary text-white rounded shadow"
   style="z-index:2147483647;">{{ _e('Skip to main content', true) }}</a>

<div class="main">

    @if(empty($disable_header))
    <div class="navigation-holder">
        <module type="layouts" template="menus/skin-1" template-filter="menus" id="header-layout"/>
    </div>

    @endif

    <main id="main-content" tabindex="-1">
        @yield('content')
    </main>

    @if(empty($disable_footer))
    <module type="layouts" template="footers/skin-19" id="footer-layout" template-filter="footers" />
    @endif

</div>

<script src="{{ asset('templates/big/dist/build/app.js') }}"></script>

{!! meta_tags_footer() !!}

</body>
