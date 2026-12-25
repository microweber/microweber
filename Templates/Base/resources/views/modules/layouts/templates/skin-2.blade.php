{{--
 type: layout
 name: Simple Title and Text
 position: 2
 categories: Titles
--}}
@php $sid = $params['id'] ?? ''; @endphp

<style>
    .nwtt-{{ $sid }} { padding: 50px 0; }
    .nwtt-{{ $sid }} .nw-hr { position: relative; display: inline-block; padding-bottom: 14px; margin-bottom: 18px; }
    .nwtt-{{ $sid }} .nw-hr:after { content: ""; position: absolute; left: 50%; bottom: 0; transform: translateX(-50%); width: 56px; height: 3px; background: #0044de; border-radius: 2px; }
    .nwtt-{{ $sid }} h2 { font-size: 34px; font-weight: 700; color: #212529; margin: 0; }
    .nwtt-{{ $sid }} p.lead { color: #6a7180; font-size: 17px; line-height: 1.7; margin: 10px auto 0; max-width: 680px; }
</style>

<section class="nwtt-{{ $sid }} section edit safe-mode nodrop" field="layout-skin-2-{{ $sid }}" rel="module">
    <div class="container" style="max-width: 760px;">
        <div class="row">
            <div class="col-12 text-center allow-drop">
                <h2 class="nw-hr">Build a website, it's easy and free</h2>
                <p class="lead">Professional developers can freely access the code, exchanging their knowledge and contributions with the rest of the open-source community</p>
            </div>
        </div>
    </div>
</section>
