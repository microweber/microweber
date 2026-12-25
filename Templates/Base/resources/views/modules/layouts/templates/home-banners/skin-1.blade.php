{{--
 type: layout
 name: Home Banner
 position: 2
 categories: Home Banners
--}}
@php $sid = $params['id'] ?? ''; @endphp

<style>
    .nwb-hero-{{ $sid }} { position: relative; min-height: 540px; display: flex; background: #0b1b3a; }
    .nwb-hero-{{ $sid }} .nwb-hero-bg { position: absolute; inset: 0; background-image: url('{{ asset('templates/base/img/layouts/slide-1.png') }}'); background-size: cover; background-position: center; }
    .nwb-hero-{{ $sid }} .nwb-hero-overlay { position: absolute; inset: 0; background: linear-gradient(90deg, rgba(11,27,58,.82) 0%, rgba(11,27,58,.55) 45%, rgba(11,27,58,.15) 100%); }
    .nwb-hero-{{ $sid }} .nwb-hero-inner { position: relative; z-index: 2; align-self: center; width: 100%; }
    .nwb-hero-{{ $sid }} h1 { color: #fff !important; font-size: 44px; font-weight: 700; line-height: 1.12; margin: 0 0 18px; text-shadow: 0 2px 18px rgba(0,0,0,.45); }
    .nwb-hero-{{ $sid }} p.lead { color: #fff !important; font-size: 18px; line-height: 1.6; margin: 0 0 26px; text-shadow: 0 1px 10px rgba(0,0,0,.4); }
    @media (max-width: 767px) { .nwb-hero-{{ $sid }} h1 { font-size: 30px; } .nwb-hero-{{ $sid }} { min-height: 420px; } }
</style>

<section class="nwb-hero-{{ $sid }} edit safe-mode nodrop" field="layout-home-banners-skin-1-{{ $sid }}" rel="module">
    <div class="nwb-hero-bg"></div>
    <div class="nwb-hero-overlay"></div>
    <div class="nwb-hero-inner">
        <div class="container">
            <div class="allow-drop" style="max-width: 640px;">
                <h1>This is the default <br>template of Microweber</h1>
                <p class="lead">Drag and drop open-source website builder<br>and CMS of new generation.</p>
                <div class="element">
                    <module type="btn" button_text="Call to action" button_style="btn-primary"/>
                </div>
            </div>
        </div>
    </div>
</section>
