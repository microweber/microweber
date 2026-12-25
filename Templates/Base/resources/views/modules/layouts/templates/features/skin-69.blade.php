{{--
 type: layout
 name: Counters Band
 position: 69
 categories: Features
--}}
@php $sid = $params['id'] ?? ''; @endphp

<style>
    .nwcb-{{ $sid }} { background: #0044de url('{{ asset('templates/base/img/layouts/features-bg.png') }}') no-repeat center center; background-size: cover; padding: 70px 0; }
    .nwcb-{{ $sid }} .nwcb-item { text-align: center; color: #fff; }
    .nwcb-{{ $sid }} .nwcb-item i { font-size: 44px; opacity: .95; }
    .nwcb-{{ $sid }} .nwcb-num { font-size: 42px; font-weight: 800; line-height: 1; margin: 14px 0 6px; }
    .nwcb-{{ $sid }} .nwcb-label { font-size: 15px; opacity: .9; margin: 0; }
    @media (max-width: 767px) { .nwcb-{{ $sid }} .nwcb-item { margin-bottom: 26px; } }
</style>

<section class="nwcb-{{ $sid }} edit safe-mode nodrop" field="layout-features-skin-69-{{ $sid }}" rel="module">
    <div class="container">
        <div class="row col-lg-11 mx-auto">
            <div class="col-6 col-lg-3 nwcb-item cloneable">
                <i class="mdi mdi-weather-sunny safe-element"></i>
                <div class="nwcb-num safe-element">300</div>
                <p class="nwcb-label">Sunny days</p>
            </div>
            <div class="col-6 col-lg-3 nwcb-item cloneable">
                <i class="mdi mdi-book-open-page-variant-outline safe-element"></i>
                <div class="nwcb-num safe-element">50</div>
                <p class="nwcb-label">New books</p>
            </div>
            <div class="col-6 col-lg-3 nwcb-item cloneable">
                <i class="mdi mdi-handshake-outline safe-element"></i>
                <div class="nwcb-num safe-element">100</div>
                <p class="nwcb-label">New friends</p>
            </div>
            <div class="col-6 col-lg-3 nwcb-item cloneable">
                <i class="mdi mdi-brain safe-element"></i>
                <div class="nwcb-num safe-element">1000</div>
                <p class="nwcb-label">Hours coding</p>
            </div>
        </div>
    </div>
</section>
