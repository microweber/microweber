@extends('templates.base::layouts.master')

@section('head')
<style>
    body.Portfolio,
    body.Portfolio .mw-main,
    body.Portfolio main,
    body.Portfolio .edit {
        background: #dfe0e2;
        color: #1a1a1a;
    }
    body.Portfolio main {
        padding: 0 24px;
        margin: 0;
        box-sizing: border-box;
    }
    body.Portfolio .pf { margin-left: -24px; margin-right: -24px; }
    .pf {
        background: #dfe0e2;
        color: #1a1a1a;
        font-family: Palatino, "Palatino Linotype", "Book Antiqua", Georgia, serif;
        min-height: 100vh;
    }
    .pf a { color: #1a1a1a; text-decoration: none; }
    .pf-bar {
        display: grid;
        grid-template-columns: 1fr auto 1fr;
        align-items: center;
        padding: 26px 52px 0;
    }
    .pf-nav {
        display: flex;
        gap: 28px;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .pf-nav a,
    .pf-foot a {
        font-size: 15px;
        line-height: 1;
    }
    .pf-brand {
        font-size: 18px;
        line-height: 1;
        text-align: center;
    }
    .pf-social {
        display: flex;
        justify-content: flex-end;
        gap: 14px;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .pf-social a {
        display: block;
        width: 22px;
        height: 22px;
    }
    .pf-social svg { display: block; width: 22px; height: 22px; }
    .pf h1 {
        margin: 78px 24px 64px;
        text-align: center;
        font-family: Palatino, "Palatino Linotype", "Book Antiqua", Georgia, serif;
        font-weight: 400;
        font-size: 42px;
        line-height: 1.28;
        color: #1a1a1a;
    }
    .pf-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        column-gap: 20px;
        row-gap: 88px;
        max-width: 1240px;
        margin: 0 auto;
        padding: 0 50px;
    }
    .pf-grid img {
        width: 100%;
        height: auto;
        display: block;
    }
    .pf-foot {
        text-align: center;
        padding: 86px 20px 56px;
    }
    .pf-foot .pf-nav {
        justify-content: center;
        margin-bottom: 28px;
    }
    .pf-foot .pf-social { justify-content: center; }
    @media (max-width: 700px) {
        .pf-bar {
            grid-template-columns: 1fr;
            justify-items: center;
            gap: 14px;
            padding: 18px 16px 0;
        }
        .pf-nav { gap: 16px; flex-wrap: wrap; justify-content: center; }
        .pf-social { justify-content: center; }
        .pf h1 { font-size: 28px; margin: 36px 16px 28px; }
        .pf-grid { padding: 0 16px; column-gap: 10px; row-gap: 16px; }
        .pf-foot { padding: 36px 16px 32px; }
    }
</style>
@endsection

@section('content')
    <div class="edit" data-layout-container field="content" rel="content">
        <div class="pf">
            <header class="pf-bar">
                <nav class="pf-nav" aria-label="Primary">
                    <a href="#work">Work</a>
                    <a href="#shop">Shop</a>
                    <a href="#blog">Blog</a>
                    <a href="#contact">Contact</a>
                </nav>
                <div class="pf-brand">Portfolio</div>
                <ul class="pf-social">
                    <li><a href="#" aria-label="Facebook"><svg viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="16" r="16" fill="#111"/><path fill="#fff" d="M18.4 25v-7.2h2.4l.4-2.8h-2.8v-1.8c0-.8.2-1.3 1.4-1.3H21V9.1c-.3 0-1.2-.1-2.2-.1-2.2 0-3.6 1.3-3.6 3.7v2.3H13v2.8h2.2V25h3.2z"/></svg></a></li>
                    <li><a href="#" aria-label="Twitter"><svg viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="16" r="16" fill="#111"/><path fill="#fff" d="M23 11.6c-.6.3-1.2.4-1.9.5.7-.4 1.2-1.1 1.4-1.8-.6.4-1.4.7-2.1.9A3.2 3.2 0 0 0 15 14.2c0 .3 0 .5.1.7-2.7-.1-5.1-1.4-6.7-3.4-.3.5-.4 1-.4 1.6 0 1.1.6 2.1 1.4 2.7-.5 0-1-.2-1.5-.4 0 1.6 1.1 2.9 2.6 3.2-.3.1-.6.1-.9.1-.2 0-.4 0-.6-.1.4 1.3 1.6 2.2 3 2.3A6.5 6.5 0 0 1 9 22.2 9.1 9.1 0 0 0 14 23.7c6 0 9.3-5 9.3-9.3v-.4c.6-.5 1.2-1.1 1.7-1.8z"/></svg></a></li>
                    <li><a href="#" aria-label="Instagram"><svg viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="16" r="16" fill="#111"/><rect x="9" y="9" width="14" height="14" rx="4" fill="none" stroke="#fff" stroke-width="1.6"/><circle cx="16" cy="16" r="3.3" fill="none" stroke="#fff" stroke-width="1.6"/><circle cx="20.6" cy="11.5" r="1" fill="#fff"/></svg></a></li>
                </ul>
            </header>
            <h1>It’s great to be yourself.<br>Follow us!</h1>
            <div class="pf-grid" id="work">
                <img src="{{ template_asset('img/content/tex-mex.png') }}" alt="Tex-Mex by T-Rex">
                <img src="{{ template_asset('img/content/pay-off.png') }}" alt="The Pay Off">
                <img id="shop" src="{{ template_asset('img/content/comfort.png') }}" alt="Comfort Wants You Dead">
                <img id="blog" src="{{ template_asset('img/content/abilities.png') }}" alt="Abilities">
                <img src="{{ template_asset('img/content/nice-day.png') }}" alt="Have a Nice Day">
                <img src="{{ template_asset('img/content/gators.png') }}" alt="Gary Gators Locksmith">
            </div>
            <footer class="pf-foot" id="contact">
                <nav class="pf-nav" aria-label="Footer">
                    <a href="#work">Work</a>
                    <a href="#shop">Shop</a>
                    <a href="#blog">Blog</a>
                    <a href="#contact">Contact</a>
                </nav>
                <ul class="pf-social">
                    <li><a href="#" aria-label="Facebook"><svg viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="16" r="16" fill="#111"/><path fill="#fff" d="M18.4 25v-7.2h2.4l.4-2.8h-2.8v-1.8c0-.8.2-1.3 1.4-1.3H21V9.1c-.3 0-1.2-.1-2.2-.1-2.2 0-3.6 1.3-3.6 3.7v2.3H13v2.8h2.2V25h3.2z"/></svg></a></li>
                    <li><a href="#" aria-label="Twitter"><svg viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="16" r="16" fill="#111"/><path fill="#fff" d="M23 11.6c-.6.3-1.2.4-1.9.5.7-.4 1.2-1.1 1.4-1.8-.6.4-1.4.7-2.1.9A3.2 3.2 0 0 0 15 14.2c0 .3 0 .5.1.7-2.7-.1-5.1-1.4-6.7-3.4-.3.5-.4 1-.4 1.6 0 1.1.6 2.1 1.4 2.7-.5 0-1-.2-1.5-.4 0 1.6 1.1 2.9 2.6 3.2-.3.1-.6.1-.9.1-.2 0-.4 0-.6-.1.4 1.3 1.6 2.2 3 2.3A6.5 6.5 0 0 1 9 22.2 9.1 9.1 0 0 0 14 23.7c6 0 9.3-5 9.3-9.3v-.4c.6-.5 1.2-1.1 1.7-1.8z"/></svg></a></li>
                    <li><a href="#" aria-label="Instagram"><svg viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="16" r="16" fill="#111"/><rect x="9" y="9" width="14" height="14" rx="4" fill="none" stroke="#fff" stroke-width="1.6"/><circle cx="16" cy="16" r="3.3" fill="none" stroke="#fff" stroke-width="1.6"/><circle cx="20.6" cy="11.5" r="1" fill="#fff"/></svg></a></li>
                </ul>
            </footer>
        </div>
    </div>
@endsection
