{{--
 type: layout
 name: Parallax Image
 position: 7
 categories: Misc
--}}
@php $sid = $params['id'] ?? ''; @endphp

<style>
    .nwpx-{{ $sid }} { min-height: 460px; background-image: url('{{ asset('templates/base/img/layouts/parallax.png') }}'); background-size: cover; background-position: center 35%; background-repeat: no-repeat; }
    @media (max-width: 991px) { .nwpx-{{ $sid }} { min-height: 300px; } }
</style>

<section class="nwpx-{{ $sid }} edit safe-mode nodrop" field="layout-skin-7-{{ $sid }}" rel="module">
    <div class="container"><div class="allow-drop" style="min-height: 420px;"></div></div>
</section>
