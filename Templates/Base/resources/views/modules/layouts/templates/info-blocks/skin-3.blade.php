{{--
 type: layout
 name: Info Block (two cards)
 position: 3
 categories: Info Blocks
--}}
@php $sid = $params['id'] ?? ''; @endphp

<style>
    .nwib3-{{ $sid }} { padding: 50px 0; }
    .nwib3-{{ $sid }} .nwib3-item img { width: 100%; height: 300px; object-fit: cover; border-radius: 10px; }
    .nwib3-{{ $sid }} .nwib3-item h2 { font-size: 26px; font-weight: 700; color: #212529; margin: 22px 0 10px; text-align: center; }
    .nwib3-{{ $sid }} .nwib3-item p { color: #6a7180; font-size: 15px; line-height: 1.65; margin: 0; text-align: center; }
    @media (max-width: 991px) { .nwib3-{{ $sid }} .nwib3-item { margin-bottom: 36px; } }
</style>

<section class="nwib3-{{ $sid }} section edit safe-mode nodrop" field="layout-info-blocks-skin-3-{{ $sid }}" rel="module">
    <div class="container">
        <div class="row col-lg-10 mx-auto">
            <div class="col-lg-6 nwib3-item allow-drop">
                <img src="{{ asset('templates/base/img/layouts/img-5.png') }}" alt="New generation">
                <h2>It is the new generation</h2>
                <p>The Website builder is an open-source content management system and website builder. It is based on the PHP programming language and the Laravel web application framework.</p>
            </div>
            <div class="col-lg-6 nwib3-item allow-drop">
                <img src="{{ asset('templates/base/img/layouts/img-6.png') }}" alt="Unique design">
                <h2>Unique design</h2>
                <p>The Website builder is an open-source content management system and website builder. It is based on the PHP programming language and the Laravel web application framework.</p>
            </div>
        </div>
    </div>
</section>
