{{--
 type: layout
 name: Info Block (image right)
 position: 7
 categories: Info Blocks
--}}
@php $sid = $params['id'] ?? ''; @endphp

<style>
    .nwib7-{{ $sid }} { overflow: hidden; }
    .nwib7-{{ $sid }} .nwib-row { display: flex; flex-wrap: wrap; align-items: stretch; }
    .nwib7-{{ $sid }} .nwib-img { min-height: 460px; background-image: url('{{ asset('templates/base/img/layouts/img-2.png') }}'); background-size: cover; background-position: center; }
    .nwib7-{{ $sid }} .nwib-text { display: flex; align-items: center; }
    .nwib7-{{ $sid }} .nwib-card { background: #fff; box-shadow: 0 24px 60px -30px rgba(16,42,67,.4); border-radius: 10px; padding: 46px 48px; margin: 40px; }
    .nwib7-{{ $sid }} .nwib-card .nw-hr { position: relative; display: inline-block; padding-bottom: 14px; margin-bottom: 16px; }
    .nwib7-{{ $sid }} .nwib-card .nw-hr:after { content: ""; position: absolute; left: 0; bottom: 0; width: 56px; height: 3px; background: #0044de; border-radius: 2px; }
    .nwib7-{{ $sid }} .nwib-card h2 { font-size: 30px; font-weight: 700; color: #212529; margin: 0; }
    .nwib7-{{ $sid }} .nwib-card p { color: #6a7180; font-size: 15.5px; line-height: 1.7; margin: 0; }
    @media (max-width: 991px) { .nwib7-{{ $sid }} .nwib-img { min-height: 300px; flex: 0 0 100%; order: 1; } .nwib7-{{ $sid }} .nwib-text { flex: 0 0 100%; order: 2; } .nwib7-{{ $sid }} .nwib-card { margin: 24px; } }
</style>

<section class="nwib7-{{ $sid }} edit safe-mode nodrop" field="layout-info-blocks-skin-7-{{ $sid }}" rel="module">
    <div class="nwib-row">
        <div class="nwib-text col-12 col-lg-6 col-xl-7">
            <div class="nwib-card allow-drop">
                <h2 class="nw-hr">Do design and code</h2>
                <p>The Website builder is an open-source content management system and website builder. It is based on the PHP programming language and the Laravel web application framework, using drag and drop and allowing users to quickly create content, while scheduling and managing multiple displays.</p>
                <div class="element" style="margin-top: 18px;">
                    <module type="btn" button_text="More about this" button_style="btn-outline-primary"/>
                </div>
            </div>
        </div>
        <div class="nwib-img col-12 col-lg-6 col-xl-5"></div>
    </div>
</section>
