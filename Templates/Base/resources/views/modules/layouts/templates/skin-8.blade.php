{{--
 type: layout
 name: Blog Posts and Promo
 position: 8
 categories: Blog
--}}
@php $sid = $params['id'] ?? ''; @endphp

<style>
    .nwbl-{{ $sid }} { padding: 60px 0; }
    .nwbl-{{ $sid }} .nwbl-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 20px; }
    .nwbl-{{ $sid }} .nwbl-head h2 { font-size: 28px; font-weight: 700; color: #212529; position: relative; padding-bottom: 14px; margin: 0; }
    .nwbl-{{ $sid }} .nwbl-head h2:after { content: ""; position: absolute; left: 0; bottom: 0; width: 56px; height: 3px; background: #0044de; border-radius: 2px; }
    .nwbl-{{ $sid }} .nwbl-head a { color: #0044de; font-weight: 600; text-decoration: none; }
    .nwbl-{{ $sid }} .nwbl-post { padding: 18px 0; border-bottom: 1px solid #edf0f5; }
    .nwbl-{{ $sid }} .nwbl-post h3 { font-size: 20px; font-weight: 700; color: #212529; margin: 0 0 6px; }
    .nwbl-{{ $sid }} .nwbl-date { font-size: 13px; color: #9aa1ad; margin: 0 0 8px; }
    .nwbl-{{ $sid }} .nwbl-post p { color: #6a7180; font-size: 14.5px; line-height: 1.6; margin: 0 0 8px; }
    .nwbl-{{ $sid }} .nwbl-post a.more { color: #0044de; font-weight: 600; text-decoration: none; font-size: 14px; }
    .nwbl-{{ $sid }} .nwbl-promo { background: #0044de; color: #fff; border-radius: 10px; padding: 40px 34px; height: 100%; display: flex; flex-direction: column; justify-content: center; text-align: center; }
    .nwbl-{{ $sid }} .nwbl-promo i { font-size: 44px; margin-bottom: 16px; }
    .nwbl-{{ $sid }} .nwbl-promo h4 { font-size: 20px; font-weight: 700; margin: 0 0 10px; }
    .nwbl-{{ $sid }} .nwbl-promo p { font-size: 15px; line-height: 1.6; margin: 0 0 18px; opacity: .92; }
    .nwbl-{{ $sid }} .nwbl-promo .btn-promo { background: #fff; color: #0044de; border-radius: 6px; padding: 10px 24px; font-weight: 600; text-decoration: none; display: inline-block; }
</style>

<section class="nwbl-{{ $sid }} section edit safe-mode nodrop" field="layout-skin-8-{{ $sid }}" rel="module">
    <div class="container">
        <div class="row col-lg-10 mx-auto">
            <div class="col-12 col-lg-8 allow-drop">
                <div class="nwbl-head">
                    <h2>Last blog posts</h2>
                    <a href="#">Browse Articles</a>
                </div>
                <div class="nwbl-post">
                    <h3>Riding at your favourite destination</h3>
                    <p class="nwbl-date">Latest · 4 min read</p>
                    <p>It is a long established fact that a reader will be distracted by the readable content of a page when looking at its layout and typography.</p>
                    <a class="more" href="#">Read more &rarr;</a>
                </div>
                <div class="nwbl-post">
                    <h3>Around the world</h3>
                    <p class="nwbl-date">Latest · 6 min read</p>
                    <p>It is a long established fact that a reader will be distracted by the readable content of a page when looking at its layout and typography.</p>
                    <a class="more" href="#">Read more &rarr;</a>
                </div>
            </div>
            <div class="col-12 col-lg-4">
                <div class="nwbl-promo allow-drop">
                    <i class="mdi mdi-rss"></i>
                    <h4>Stay in the loop</h4>
                    <p>Subscribe for the latest news, tips and updates from our team.</p>
                    <a class="btn-promo" href="#">Subscribe</a>
                </div>
            </div>
        </div>
    </div>
</section>
