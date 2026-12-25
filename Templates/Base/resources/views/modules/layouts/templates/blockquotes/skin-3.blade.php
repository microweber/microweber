{{--
 type: layout
 name: Testimonial (dark)
 position: 3
 categories: Testimonials
--}}
@php $sid = $params['id'] ?? ''; @endphp

<style>
    .nwtst-{{ $sid }} { background: #1b2230; padding: 70px 0; }
    .nwtst-{{ $sid }} .nwtst-head { text-align: center; }
    .nwtst-{{ $sid }} .nwtst-head h2 { color: #fff; font-size: 30px; font-weight: 700; position: relative; display: inline-block; padding-bottom: 16px; margin: 0 0 40px; }
    .nwtst-{{ $sid }} .nwtst-head h2:after { content: ""; position: absolute; left: 50%; bottom: 0; transform: translateX(-50%); width: 56px; height: 3px; background: #0044de; border-radius: 2px; }
    .nwtst-{{ $sid }} .nwtst-avatar { width: 84px; height: 84px; border-radius: 50%; margin: 0 auto 18px; display: flex; align-items: center; justify-content: center; background: #0044de; color: #fff; font-size: 30px; font-weight: 700; }
    .nwtst-{{ $sid }} .nwtst-name { color: #fff; font-size: 20px; font-weight: 700; margin: 0; }
    .nwtst-{{ $sid }} .nwtst-role { color: #0a8bff; font-size: 14px; margin: 4px 0 20px; }
    .nwtst-{{ $sid }} .nwtst-quote { color: #c7ccd6; font-size: 18px; line-height: 1.7; max-width: 680px; margin: 0 auto; font-style: italic; }
</style>

<section class="nwtst-{{ $sid }} edit safe-mode nodrop" field="layout-blockquotes-skin-3-{{ $sid }}" rel="module">
    <div class="container">
        <div class="nwtst-head"><h2>What our clients say?</h2></div>
        <div class="allow-drop text-center">
            <div class="nwtst-avatar safe-element">JD</div>
            <p class="nwtst-name">John Doe</p>
            <p class="nwtst-role">CEO and Marketing</p>
            <p class="nwtst-quote">"Wow, this is a really great website builder. I love it! I was able to create a website myself in a very easy way. I definitely recommend it to all my friends and colleagues. Thank you!"</p>
        </div>
    </div>
</section>
