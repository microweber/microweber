{{--
 type: layout
 name: Feature Cards (three)
 position: 68
 categories: Features
--}}
@php $sid = $params['id'] ?? ''; @endphp

<style>
    .nwfc-{{ $sid }} { padding: 50px 0; }
    .nwfc-{{ $sid }} .nwfc-card { background: #fff; border: 1px solid #edf0f5; border-radius: 12px; padding: 34px 30px; height: 100%; box-shadow: 0 10px 30px -18px rgba(16,42,67,.25); transition: .2s; }
    .nwfc-{{ $sid }} .nwfc-card:hover { transform: translateY(-4px); box-shadow: 0 22px 44px -24px rgba(0,68,222,.4); }
    .nwfc-{{ $sid }} .nwfc-ic { width: 56px; height: 56px; border-radius: 12px; background: #eaf0ff; display: flex; align-items: center; justify-content: center; margin-bottom: 20px; }
    .nwfc-{{ $sid }} .nwfc-ic i { font-size: 28px; color: #0044de; }
    .nwfc-{{ $sid }} h4 { font-size: 20px; font-weight: 700; color: #212529; margin: 0 0 12px; }
    .nwfc-{{ $sid }} p { color: #6a7180; font-size: 15px; line-height: 1.65; margin: 0; }
</style>

<section class="nwfc-{{ $sid }} section edit safe-mode nodrop" field="layout-features-skin-68-{{ $sid }}" rel="module">
    <div class="container">
        <div class="row col-lg-10 mx-auto">
            <div class="mb-4 col-sm-6 col-lg-4 cloneable">
                <div class="nwfc-card allow-drop">
                    <div class="nwfc-ic safe-element"><i class="mdi mdi-monitor"></i></div>
                    <h4>Beautiful Website</h4>
                    <p>It is a long established fact that a reader will be distracted by the readable content of a page when looking at its layout.</p>
                </div>
            </div>
            <div class="mb-4 col-sm-6 col-lg-4 cloneable">
                <div class="nwfc-card allow-drop">
                    <div class="nwfc-ic safe-element"><i class="mdi mdi-palette-outline"></i></div>
                    <h4>Modern Design</h4>
                    <p>It is a long established fact that a reader will be distracted by the readable content of a page when looking at its layout.</p>
                </div>
            </div>
            <div class="mb-4 col-sm-6 col-lg-4 cloneable">
                <div class="nwfc-card allow-drop">
                    <div class="nwfc-ic safe-element"><i class="mdi mdi-cursor-default-click-outline"></i></div>
                    <h4>Easy Interface</h4>
                    <p>It is a long established fact that a reader will be distracted by the readable content of a page when looking at its layout.</p>
                </div>
            </div>
        </div>
    </div>
</section>
