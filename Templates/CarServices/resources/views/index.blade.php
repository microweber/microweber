@extends('templates.base::layouts.master')

@section('head')
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Jost:wght@400;700&display=swap">
<link rel="stylesheet" href="/vendor/microweber-packages/frontend-assets-libs/mw-icons-mind/line/style.css">
<link rel="stylesheet" href="/vendor/microweber-packages/frontend-assets-libs/mdi/css/materialdesignicons.min.css">
<style>
    body.CarServices .navigation-holder,
    body.CarServices #footer-layout,
    body.CarServices .mw-powered-by { display: none !important; }
    .garage { color: #222; background: #fff; font-family: "Jost", sans-serif; }
    .garage h1, .garage h2, .garage h3, .garage p, .garage a, .garage li, .garage label, .garage button, .garage span, .garage small {
        font-family: "Jost", sans-serif;
    }
    .garage a { text-decoration: none; }
    .garage, .garage * { box-sizing: border-box; }
    .garage { overflow-x: hidden; }
    .garage-header { position: relative; z-index: 5; background: rgb(0, 48, 152); color: #fff; }
    .garage-bar {
        display: flex; align-items: center; justify-content: space-between; gap: 16px;
        max-width: 1180px; margin: 0 auto; padding: 22px 20px; min-height: 106px; position: relative;
    }
    .garage a.garage-wordmark {
        color: #fff; font-weight: 400; font-size: 20px; letter-spacing: 0;
        display: inline-flex; align-items: center; width: 210px; height: 54px; line-height: 54px; white-space: nowrap;
    }
    .garage-nav { display: flex; gap: 18px; list-style: none; margin: 0; padding: 0; }
    .garage-nav a { color: #fff; font-size: 20px; }
    .garage-burger { display: none; width: 25px; height: 25px; padding: 0; border: 0; background: transparent; color: #fff; align-items: center; justify-content: center; }
    .garage-burger span, .garage-burger span:before, .garage-burger span:after { display: block; width: 22px; height: 2px; background: currentColor; position: relative; }
    .garage-burger span:before, .garage-burger span:after { content: ""; position: absolute; left: 0; }
    .garage-burger span:before { top: -7px; }
    .garage-burger span:after { top: 7px; }
    .garage-hero {
        min-height: 800px; display: flex; align-items: center; justify-content: center;
        text-align: center; color: #fff; background: #1c1c1c center / cover no-repeat;
        position: relative;
    }
    .garage-hero::before { content: ""; position: absolute; inset: 0; background: rgba(0,0,0,0.28); }
    .garage-hero-copy { position: relative; z-index: 1; width: 100%; max-width: none; padding: 80px 24px; }
    .garage-hero-nav {
        position: absolute; top: 50%; z-index: 2; width: 60px; height: 60px; padding: 0; border: 0; border-radius: 50%;
        background-color: rgb(245, 245, 245); background-repeat: no-repeat; background-position: center; background-size: 40px 40px;
        background-image: url("data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' height='40' viewBox='0 -960 960 960' width='40'><path d='M530.565-480.41 339.796-671.436l35.794-35.794 226.563 226.82L375.59-253.847l-35.794-35.794L530.565-480.41Z'/></svg>");
        cursor: pointer;
    }
    .garage-hero-prev { left: 50px; transform: translateY(-50%) scaleX(-1); }
    .garage-hero-next { right: 50px; transform: translateY(-50%); }
    .garage-dots { position: absolute; left: 0; right: 0; bottom: 30px; z-index: 2; display: flex; justify-content: center; gap: 8px; }
    .garage-dots span { width: 15px; height: 15px; border-radius: 50%; background: #fff; opacity: 0.2; }
    .garage-dots span:first-child { opacity: 1; }
    .garage-hero h1 { color: #fff; font-size: 62px; font-weight: 400; letter-spacing: 0; margin: 0 0 18px; line-height: 93px; white-space: nowrap; }
    .garage .garage-hero p { margin: 0 0 28px; font-size: 20px; letter-spacing: 0.08em; color: #fff !important; }
    .garage a.garage-btn, .garage button.garage-btn {
        display: inline-flex; align-items: center; justify-content: center; box-sizing: border-box;
        background: rgb(0, 48, 152); color: #fff; min-height: 64px; padding: 16px 53px;
        font-size: 20px; font-weight: 600; border: 0; border-radius: 1px; cursor: pointer;
    }
    .garage-wrap { max-width: 1040px; margin: 0 auto; padding: 28px 20px; }
    .garage-contact {
        display: grid; grid-template-columns: 280px 1fr; background: #ececec; margin-top: 28px;
    }
    .garage-contact-copy { padding: 36px 28px; }
    .garage-contact h2 { margin: 0 0 22px; font-size: 32px; }
    .garage-contact p { margin: 0 0 14px; }
    .garage-contact a { color: #1a3fbf; }
    .garage-map { width: 100%; height: 606px; min-height: 606px; border: 0; display: block; object-fit: cover; }
    .garage-contact .garage-social { gap: 21px; }
    .garage-contact .garage-social a,
    .garage-contact .garage-social .mdi,
    .garage-contact .garage-social .mdi:before { color: rgb(0, 48, 152); }
    .garage-contact .garage-social .mdi { font-size: 40px; line-height: 1; font-family: "Material Design Icons"; }
    .garage-after { max-width: 860px; margin: 28px auto 0; text-align: center; }
    .garage-after p { margin: 0 0 8px; }
    .garage-after a { color: rgb(0, 48, 152); }
    .garage-pills { list-style: none; display: flex; justify-content: center; gap: 5px; margin: 12px 0 0; padding: 0; }
    .garage-pills a {
        width: 45px; height: 45px; border-radius: 50%; background: #fff;
        display: inline-flex; align-items: center; justify-content: center; color: rgb(0, 48, 152);
    }
    .garage-pills .mdi,
    .garage-pills .mdi:before { color: rgb(0, 48, 152); font-size: 24px; line-height: 1; font-family: "Material Design Icons"; }
    .garage-about p { color: #444; line-height: 1.6; max-width: 820px; margin: 18px auto; }
    .garage-suits { text-align: center; color: #666; margin: 10px 0 22px; }
    .garage-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; }
    .garage-grid img { width: 100%; height: 150px; object-fit: cover; display: block; }
    .garage-services { text-align: center; padding: 64px 20px 20px; }
    .garage-services h2, .garage-comfort h2, .garage-promos h2, .garage-reviews h2, .garage-request h2 {
        font-size: 52px; font-weight: 700; line-height: 78px; margin: 0 0 8px;
    }
    .garage-services .garage-lead { color: #888; margin: 0 0 28px; }
    .garage-service-row {
        max-width: 1040px; margin: 0 auto 40px; display: grid;
        grid-template-columns: 180px 1fr 320px; gap: 24px; text-align: left; align-items: center;
    }
    .garage-service-nav { list-style: none; margin: 0; padding: 0 16px 0 0; border-right: 1px solid #ddd; }
    .garage-service-nav li { margin: 0 0 14px; color: #9a9a9a; font-size: 13px; letter-spacing: 0.04em; }
    .garage-service-nav .is-on { color: #222; font-weight: 700; }
    .garage-service-row h3 { margin: 0 0 10px; font-size: 28px; }
    .garage-service-row ul.garage-items { margin: 0; padding-left: 0; list-style: none; color: #444; line-height: 1.7; }
    .garage-service-row img { width: 100%; height: 180px; object-fit: cover; }
    .garage-comfort { background: #f3f3f3; text-align: center; padding: 70px 20px; }
    .garage-comfort .garage-lead { color: #777; margin: 0 0 36px; }
    .garage-comfort-grid { max-width: 900px; margin: 0 auto; display: grid; grid-template-columns: repeat(3, 1fr); gap: 18px; }
    .garage-comfort h3 { margin: 10px 0 6px; }
    .garage-comfort p { color: #666; font-size: 14px; margin: 0; }
    .garage-mark { display: inline-block; width: 72px; height: 72px; font-family: icomoon; font-style: normal; font-size: 72px; line-height: 72px; color: #000; font-weight: 400; }
    .garage-mark:before { font-family: icomoon; }
    .garage-promos { padding: 70px 20px; }
    .garage-promos h2 { text-align: center; }
    .garage-promos .garage-lead { text-align: center; color: #888; }
    .garage-promo {
        max-width: 980px; margin: 28px auto; display: grid; grid-template-columns: 1fr 360px; gap: 28px; align-items: center;
    }
    .garage-promo img { width: 100%; height: 210px; object-fit: cover; }
    .garage-date { color: #999; font-size: 12px; letter-spacing: 0.08em; }
    .garage-promo h3 { margin: 8px 0; font-size: 44px; font-weight: 400; line-height: 66px; }
    .garage-promo h3.garage-oil { max-width: 497px; }
    .garage-promo a { color: #1a3fbf; }
    .garage-reviews { background: #f3f3f3; padding: 70px 20px; }
    .garage-reviews h2 { text-align: center; }
    .garage-review-row { max-width: 1140px; margin: 0 auto; display: flex; align-items: center; gap: 16px; }
    .garage-review-grid { flex: 1; display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
    .garage-arrow {
        flex: 0 0 50px; width: 50px; height: 50px; border: 0; border-radius: 50%;
        background: #f5f5f5; color: #000; font-size: 30px; line-height: 50px; padding: 0; cursor: pointer;
    }
    .garage-review { background: #fff; border: 1px solid #e5e5e5; padding: 22px; }
    .garage-review h3 { margin: 0; text-align: center; }
    .garage-review .garage-car { text-align: center; color: #666; margin: 4px 0 10px; font-size: 14px; }
    .garage-review p { margin: 0; color: #444; }
    .garage-request { padding: 70px 20px 40px; }
    .garage-request h2 { text-align: center; }
    .garage-request .garage-lead { text-align: center; color: #777; }
    .garage-form { max-width: 860px; margin: 24px auto 0; display: grid; grid-template-columns: 1fr 1fr; gap: 12px 18px; }
    .garage-form .garage-wide { grid-column: 1 / -1; }
    .garage-field { display: flex; flex-direction: column; gap: 6px; }
    .garage-review p.garage-stars { color: #f5b301; letter-spacing: 3px; text-align: center; margin: 0 0 10px; font-size: 20px; }
    .garage-form label { font-weight: 600; }
    .garage-form input, .garage-form select, .garage-form textarea {
        width: 100%; border: 1px solid #ccc; padding: 10px; font: inherit;
    }
    .garage-footer { background: rgb(0, 48, 152); color: #fff; padding: 48px 20px 20px; }
    .garage-footer-grid { max-width: 1040px; margin: 0 auto; display: grid; grid-template-columns: 1.3fr 1fr 1fr; gap: 18px; }
    .garage-footer h2 { color: #fff; font-size: 28px; margin: 0 0 10px; }
    .garage-footer p, .garage-footer a { color: #fff; }
    .garage-footer ul { list-style: none; display: flex; gap: 14px; margin: 12px 0 0; padding: 0; }
    .garage-copy { max-width: 1040px; margin: 16px auto 0; color: #fff; text-align: start; padding: 8px 0 0; font-size: 14px; }
    .garage-social { display: flex; gap: 14px; margin-top: 8px; }
    .garage-social-label { margin: 12px 0 8px; }
    .garage-footer ul.garage-social-row { list-style: none; display: flex; gap: 8px; margin: 0; padding: 0; }
    .garage-social-row a {
        width: 36px; height: 36px; border: 1px solid #fff; border-radius: 50%;
        display: inline-flex; align-items: center; justify-content: center; color: #fff;
    }
    .garage-social-row .mdi { color: #fff; font-size: 24px; line-height: 1; font-family: "Material Design Icons"; }
    @media (max-width: 1024px) {
        .garage-nav { display: none; }
        .garage-burger { display: inline-flex; }
        .garage-header.is-open .garage-nav { display: flex; flex-direction: column; position: absolute; right: 12px; top: 100%; background: rgb(0, 48, 152); min-width: 180px; padding: 8px 0; z-index: 6; }
        .garage-contact, .garage-service-row, .garage-comfort-grid, .garage-promo, .garage-footer-grid, .garage-form { display: grid; grid-template-columns: 1fr; }
        .garage-review-grid { grid-template-columns: 1fr; }
        .garage-grid { grid-template-columns: 1fr 1fr; }
        .garage-form .garage-wide { grid-column: auto; }
    }
    @media (max-width: 1024px) {
        .garage-services h2, .garage-comfort h2, .garage-promos h2, .garage-reviews h2, .garage-request h2 {
            font-size: 24.71px; line-height: 37px;
        }
    }
    @media (max-width: 767px) {
        .garage-copy { width: fit-content; margin-left: auto; margin-right: auto; text-align: center; }
    }
    @media (max-width: 1279px) {
        .garage-hero-copy { padding-left: 24px; padding-right: 24px; box-sizing: border-box; }
        .garage-hero h1 {
            white-space: normal;
            width: auto;
            max-width: 100%;
            margin-left: 0;
            font-size: 42px;
            line-height: 1.2;
        }
    }
    @media (max-width: 575px) {
        .garage-hero-copy { padding: 48px 20px; overflow: hidden; }
        .garage-hero h1 {
            font-size: 32px; font-weight: 400; line-height: 1.25; white-space: normal;
            width: auto; max-width: 100%; margin-left: 0; text-align: center;
        }
        .garage-hero-nav { width: 50px; height: 50px; top: 347px; background-color: transparent; }
        .garage-hero-prev { left: 10px; transform: scaleX(-1); }
        .garage-hero-next { right: 10px; transform: none; }
        .garage-map { height: 400px; min-height: 400px; }
    }
/* mw-menu-close */
.garage-header.is-open .garage-burger { position: relative; }
.garage-header.is-open .garage-burger span { visibility: hidden; }
.garage-header.is-open .garage-burger::before {
    content: "\00d7";
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #fff;
    font-size: 32px;
    line-height: 1;
    font-weight: 300;
    pointer-events: none;
}

</style>
@endsection

@section('content')
<div class="edit" rel="content" field="content">
<div class="garage" id="top">
    <header class="garage-header">
        <div class="garage-bar">
            <a class="garage-wordmark" href="#top">AUTO REPAIR</a>
            <nav aria-label="Primary">
                <ul class="garage-nav">
                    <li><a href="#about">About us</a></li>
                    <li><a href="#services">Services</a></li>
                    <li><a href="#contacts">Contacts</a></li>
                    <li><a href="#reviews">Reviews</a></li>
                </ul>
            </nav>
            <button class="garage-burger" type="button" aria-label="Menu"><span></span></button>
        </div>
    </header>

    <section class="garage-hero" style="background-image: url('{{ template_asset('img/sofia/LaZ6LlfVZ4Q-1600.jpg') }}?v=2');">
        <button class="garage-hero-nav garage-hero-prev" type="button" aria-label="Previous slide"></button>
        <button class="garage-hero-nav garage-hero-next" type="button" aria-label="Next slide"></button>
        <div class="garage-hero-copy">
            <h1>QUALITY PROFESSIONAL SERVICE IN SOFIA</h1>
            <p>TOYOTA, HONDA, SUBARU, MERCEDES, BMW, AUDI ETC.</p>
            <a class="garage-btn" href="#request">ONLINE REGISTRATION</a>
        </div>
        <div class="garage-dots" aria-hidden="true"><span></span><span></span><span></span></div>
    </section>

    <div class="garage-wrap" id="contacts">
        <div class="garage-contact">
            <div class="garage-contact-copy">
                <h2>Contact us:</h2>
                <p><a href="tel:+123456789">+12 345 6789</a></p>
                <p><a href="mailto:email@yourwebsite.com">email@yourwebsite.com</a></p>
                <p>www.yourwebsite.com</p>
                <p>Pirckheimerstraße, 123A, Nuremberg</p>
                <p>To follow them and know about them follow us.</p>
                <p class="garage-social">
                    <a href="https://facebook.com/" aria-label="Facebook" target="_blank"><i class="mdi mdi-facebook"></i></a>
                    <a href="https://twitter.com/" aria-label="Twitter" target="_blank"><i class="mdi mdi-twitter"></i></a>
                    <a href="https://linkedin.com/" aria-label="LinkedIn" target="_blank"><i class="mdi mdi-linkedin"></i></a>
                </p>
            </div>
            <img class="garage-map" alt="Map of One Infinite Loop, Cupertino" src="{{ template_asset('img/map-cupertino.jpg') }}">
        </div>
    </div>

    <section class="garage-about" id="about">
        <div class="garage-wrap">
            <p>Welcome to the leading car service in West Nuremberg. We provide MOT Testing, Servicing, and all other repairs. Regular servicing of your vehicle can extend its life. Because all defects are found before they become a serious problem.</p>
            <p>We use the latest diagnostic equipment to keep up with the demands of modern technology. Whatever your vehicles' needs, we can provide them. Our highly skilled technicians are able to provide servicing, fault troubleshooting, and repairs to all types of vehicles.</p>
            <p class="garage-suits">Our service suits Toyota, Honda, Subaru, Nissan, Suzuki, Mazda, Mitsubishi.</p>
            <div class="garage-grid">
                <img src="{{ template_asset('img/sofia/tn-igorovsyannykov25234-1171502142.webp') }}?v=2" alt="Garage photograph">
                <img src="{{ template_asset('img/sofia/tn-igorovsyannykov26770-4202344361.webp') }}?v=2" alt="Garage photograph">
                <img src="{{ template_asset('img/sofia/tn-depositphotos-126814-2509073358.webp') }}?v=2" alt="Garage photograph">
                <img src="{{ template_asset('img/sofia/tn-emilvilsek377013-3587174337.webp') }}?v=2" alt="Garage photograph">
                <img src="{{ template_asset('img/sofia/tn-michaelmroczek199391-3064406213.webp') }}?v=2" alt="Garage photograph">
                <img src="{{ template_asset('img/sofia/tn-chadkirchoff202730-838708666.webp') }}?v=2" alt="Garage photograph">
                <img src="{{ template_asset('img/sofia/tn-depositphotos-122081-3127512995.webp') }}?v=2" alt="Garage photograph">
                <img src="{{ template_asset('img/sofia/tn-depositphotos-722814-3988242835.webp') }}?v=2" alt="Garage photograph">
            </div>
        </div>
    </section>

    <section class="garage-services" id="services">
        <h2>Our services</h2>
        <p class="garage-lead">We offer top quality servicing at best prices</p>
        <div class="garage-service-row">
            <ul class="garage-service-nav">
                <li class="is-on">ENGINE WORKS</li>
                <li>ELECTRICAL SERVICES</li>
                <li>BODY WORKS</li>
                <li>MECHANICAL WORKS</li>
                <li>TYRE REPLACEMENT AND WHEEL ALIGMENT</li>
            </ul>
            <div>
                <h3>ENGINE WORKS</h3>
                <ul class="garage-items">
                    <li>STONE CHIPS</li>
                    <li>DENTS</li>
                    <li>SCRATCHES</li>
                    <li>PLASTIC BUMBER REPAIRS</li>
                    <li>FULL RESPRAIS</li>
                    <li>CLASSIS STRAIGHTENING</li>
                </ul>
            </div>
            <img src="{{ template_asset('img/sofia/4ORysIjH-mY-1600.jpg') }}?v=2" alt="Person beside a motorcycle">
        </div>
    </section>

    <section class="garage-comfort">
        <h2>Waiting in comfort</h2>
        <p class="garage-lead">You can relax in our waiting room while your car is being repaired</p>
        <div class="garage-comfort-grid">
            <div>
                <i class="garage-mark mw-micon-Coffee" aria-hidden="true"></i>
                <h3>Tea &amp; Coffee</h3>
                <p>Tea, coffee and snacks are free for our clients</p>
            </div>
            <div>
                <i class="garage-mark mw-micon-Wifi" aria-hidden="true"></i>
                <h3>Wi-fi</h3>
                <p>You can use our free high-speed internet while waiting for your car</p>
            </div>
            <div>
                <i class="garage-mark mw-micon-Google-Play" aria-hidden="true"></i>
                <h3>TV</h3>
                <p>We have a television in a waiting room</p>
            </div>
        </div>
        <p><a class="garage-btn" href="#services">LEARN MORE</a></p>
    </section>

    <section class="garage-promos">
        <h2>Our promotions</h2>
        <p class="garage-lead">Follow our news and active promo offers</p>
        <article class="garage-promo">
            <div>
                <h3>Autumn wheels service</h3>
                <p>When it comes to tire service, having high-quality, reliable tires is essential for your safety on the road. That's why it's important to trust a professional service to ensure that your tires are in top condition. Whether you need a simple tire rotation, pressure check, or a full tire replacement, a skilled technician can provide you with the service you need to keep your vehicle running smoothly. Not only will properly maintained tires keep you safe, but they can also improve your vehicle's performance and fuel efficiency. By investing in regular tire service, you can extend the life of your tires and save money in the long run. So don't wait until it's too late – visit a tire service provider today to make sure your tires are in optimal condition.</p>
            </div>
            <img src="{{ template_asset('img/sofia/O_ufcLVTAYw-1600.jpg') }}?v=2" alt="Wheel close-up">
        </article>
        <article class="garage-promo">
            <div>
                <h3 class="garage-oil">We will change your oil for free if your bill is over 70€</h3>
                <p>You can pay with credit or debit card.</p>
            </div>
            <img src="{{ template_asset('img/sofia/IwPT9tPchsA-1600.jpg') }}?v=2" alt="Red oil bottles">
        </article>
    </section>

    <section class="garage-reviews" id="reviews">
        <h2>Our clients</h2>
        <div class="garage-review-row">
            <button class="garage-arrow" type="button" aria-label="Previous">‹</button>
            <div class="garage-review-grid">
                <article class="garage-review">
                    <p class="garage-stars" aria-label="five stars">★★★★★</p>
                    <p>A very good service. Prices are a bit high for the rendered services (oil change, tune-up &amp; new battery).</p>
                    <h3>Steven</h3>
                </article>
                <article class="garage-review">
                    <p class="garage-stars" aria-label="five stars">★★★★★</p>
                    <p>A very good service. Prices are a bit high for the rendered services (oil change, tune-up &amp; new battery).</p>
                    <h3>Steven</h3>
                    <p class="garage-car">BMW 525</p>
                </article>
            </div>
            <button class="garage-arrow" type="button" aria-label="Next">›</button>
        </div>
    </section>

    <section class="garage-request" id="request">
        <h2>Request our service</h2>
        <p class="garage-lead">Fill out the form below so that we can get in touch with you to set a convenient time</p>
        <form class="garage-form" action="#request" method="get">
            <div class="garage-field">
                <label for="garage-name">Name</label>
                <input id="garage-name" name="name" type="text">
            </div>
            <div class="garage-field">
                <label for="garage-email">Email</label>
                <input id="garage-email" name="email" type="email">
            </div>
            <div class="garage-field">
                <label for="garage-model">Car model</label>
                <select id="garage-model" name="model">
                    <option>Toyoya</option>
                    <option>Honda</option>
                    <option>Subaru</option>
                    <option>Nissan</option>
                    <option>Suzuki</option>
                    <option>Mazda</option>
                    <option>Mitsubishi</option>
                </select>
            </div>
            <div class="garage-field">
                <label for="garage-year">Year</label>
                <input id="garage-year" name="year" type="text">
            </div>
            <label class="garage-wide" for="garage-message">Message</label>
            <textarea class="garage-wide" id="garage-message" name="message" rows="4"></textarea>
            <button class="garage-btn garage-wide" type="submit">Send</button>
        </form>
        <div class="garage-after">
            <p><a href="mailto:info@company.com">info@company.com</a></p>
            <p>6100 Your address here<br>Palo Alto, CA</p>
            <ul class="garage-pills">
                <li><a href="https://facebook.com/" aria-label="Facebook" target="_blank"><i class="mdi mdi-facebook"></i></a></li>
                <li><a href="https://twitter.com/" aria-label="Twitter" target="_blank"><i class="mdi mdi-twitter"></i></a></li>
                <li><a href="https://linkedin.com/" aria-label="LinkedIn" target="_blank"><i class="mdi mdi-linkedin"></i></a></li>
            </ul>
        </div>
    </section>

    <footer class="garage-footer">
        <div class="garage-footer-grid">
            <div>
                <h2>Website Builder and CMS</h2>
                <p>Microweber is a website builder and content management system of new generation.</p>
                <ul>
                    <li><a href="#about">About us</a></li>
                    <li><a href="#services">Services</a></li>
                    <li><a href="#contacts">Contacts</a></li>
                    <li><a href="#reviews">Reviews</a></li>
                </ul>
            </div>
            <div>
                <p>Phone</p>
                <p><a href="tel:1234567890">123-456-7890</a></p>
                <p>Email</p>
                <p><a href="mailto:mail@yourcompany.com">mail@yourcompany.com</a></p>
                <p class="garage-social-label">Social</p>
                <ul class="garage-social-row">
                    <li><a href="https://facebook.com/" aria-label="Facebook"><i class="mdi mdi-facebook"></i></a></li>
                    <li><a href="https://twitter.com/" aria-label="Twitter"><i class="mdi mdi-twitter"></i></a></li>
                    <li><a href="https://linkedin.com/" aria-label="LinkedIn"><i class="mdi mdi-linkedin"></i></a></li>
                </ul>
            </div>
            <div>
                <p>California</p>
                <p>21 Lebsack Harbor Apt. 276 Palo Alto, CA</p>
                <p>New York</p>
                <p>74 Howell Islands Suite 834 Rochester, NY</p>
            </div>
        </div>
        <p class="garage-copy">© All Rights Reserved.</p>
    </footer>
</div>
<script>
    document.querySelector('.garage-burger').addEventListener('click', function () {
        document.querySelector('.garage-header').classList.toggle('is-open');
    });
</script>
<script>
/* mw-menu-close */
(function () {
    var root = document.querySelector('.garage-header');
    var btn = document.querySelector('.garage-burger');
    var nav = document.querySelector('.garage-nav');
    if (!root || !nav) return;
    function isOpen() { return root.classList.contains('is-open'); }
    function closeMenu() {
        root.classList.remove('is-open');
        if (btn) {
            btn.setAttribute('aria-expanded', 'false');
            btn.setAttribute('aria-label', 'Menu');
        }
    }
    root.addEventListener('click', function (event) {
        if (event.target.closest('a')) closeMenu();
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') closeMenu();
    });
    document.addEventListener('click', function (event) {
        if (!isOpen()) return;
        if (root.contains(event.target)) return;
        closeMenu();
    });
    if (btn) {
        btn.addEventListener('click', function () {
            var open = isOpen();
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            btn.setAttribute('aria-label', open ? 'Close menu' : 'Menu');
        });
    }
})();
</script>

</div>
@endsection
