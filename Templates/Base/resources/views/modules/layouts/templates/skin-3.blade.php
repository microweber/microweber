{{--
 type: layout
 name: Title, Text and Button
 position: 3
 categories: Titles
--}}
@php $sid = $params['id'] ?? ''; @endphp

<style>
    .nwtb-{{ $sid }} { padding: 50px 0; }
    .nwtb-{{ $sid }} .nw-hr { position: relative; display: inline-block; padding-bottom: 14px; margin-bottom: 18px; }
    .nwtb-{{ $sid }} .nw-hr:after { content: ""; position: absolute; left: 50%; bottom: 0; transform: translateX(-50%); width: 56px; height: 3px; background: #0044de; border-radius: 2px; }
    .nwtb-{{ $sid }} h2 { font-size: 34px; font-weight: 700; color: #212529; margin: 0; }
    .nwtb-{{ $sid }} p { color: #6a7180; font-size: 16px; line-height: 1.75; margin: 0; }
</style>

<section class="nwtb-{{ $sid }} section edit safe-mode nodrop" field="layout-skin-3-{{ $sid }}" rel="module">
    <div class="container">
        <div class="row">
            <div class="col-12 text-center allow-drop">
                <h2 class="nw-hr">Create a beautiful website easily</h2>
                <div class="element m-auto" style="max-width: 800px;">
                    <p>The Website builder is an open-source content management system and website builder. It is based on the PHP programming language and the Laravel web application framework, using drag and drop and allowing users to quickly create content, while scheduling and managing multiple displays.</p>
                </div>
                <div class="mw-module-container-center no-element" style="margin-top: 22px;">
                    <module type="btn" template="bootstrap" button_style="btn-primary" text="Learn more"/>
                </div>
            </div>
        </div>
    </div>
</section>
