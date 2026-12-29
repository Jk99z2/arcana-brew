<!DOCTYPE html>
<html lang="es-MX">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', $cafe['site_title'])</title>
    <meta name="description" content="@yield('description', $cafe['about'])">
    @hasSection('robots')
        <meta name="robots" content="@yield('robots')">
    @else
        {{-- Same URL with ?utm_source=... etc. is the same page --}}
        <link rel="canonical" href="{{ url()->current() }}">
    @endif
    <meta name="theme-color" content="{{ $cafe['colors']['verde'] }}">
    {{-- Link preview when the page is shared (WhatsApp, Facebook, Instagram...) --}}
    <meta property="og:type" content="website">
    <meta property="og:locale" content="es_MX">
    <meta property="og:site_name" content="{{ $cafe['name'] }}">
    <meta property="og:title" content="@yield('title', $cafe['site_title'])">
    <meta property="og:description" content="@yield('description', $cafe['about'])">
    <meta property="og:url" content="@yield('og_url', url()->current())">
    <meta property="og:image" content="{{ asset($cafe['share_image']) }}">
    <meta name="twitter:card" content="summary_large_image">

    {{-- Icons: the admin's favicon (normalized sizes) or the defaults in img/icons --}}
    <link rel="icon" href="{{ asset($cafe['icons']['32']) }}" sizes="32x32" type="image/png">
    <link rel="icon" href="{{ asset($cafe['icons']['96']) }}" sizes="96x96" type="image/png">
    <link rel="apple-touch-icon" href="{{ asset($cafe['icons']['180']) }}">
    <link rel="manifest" href="@yield('manifest', url('/site.webmanifest'))">
    {{-- Name under the icon on iPhone (otherwise the page title) --}}
    <meta name="apple-mobile-web-app-title" content="{{ $cafe['name'] }}">

    {{-- Self-hosted fonts (public/assets/fonts, OFL): no third-party requests, no render-blocking CSS --}}
    <link rel="preload" href="{{ asset('assets/fonts/titan-one-v17-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ asset('assets/fonts/nunito-v32-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    @stack('head')

    <style>
        :root {
            {{-- Palette is editable in /admin; defaults live in App\Support\CafeSettings::COLORS --}}
            @foreach ($cafe['colors'] as $var => $hex)
            --{{ $var }}: {{ $hex }};
            @endforeach
        }

        @font-face {
            font-family: 'Titan One'; font-style: normal; font-weight: 400; font-display: swap;
            src: url('{{ asset('assets/fonts/titan-one-v17-latin.woff2') }}') format('woff2');
        }
        @font-face {
            font-family: 'Nunito'; font-style: normal; font-weight: 400 800; font-display: swap;
            src: url('{{ asset('assets/fonts/nunito-v32-latin.woff2') }}') format('woff2');
        }

        *, *::before, *::after { box-sizing: border-box; }
        [hidden] { display: none !important; }

        html { scroll-behavior: smooth; scroll-padding-top: 90px; }
        body {
            margin: 0;
            font-family: 'Nunito', system-ui, sans-serif;
            color: var(--cafe);
            background: var(--crema-claro);
            line-height: 1.5;
        }
        img { max-width: 100%; display: block; }
        a { color: inherit; }
        h1, h2, h3 { font-family: 'Titan One', 'Nunito', sans-serif; font-weight: 400; margin: 0; line-height: 1.05; }
        button { font: inherit; cursor: pointer; }
        .container { width: min(1120px, 92%); margin-inline: auto; }

        /* Header */
        .site-header {
            position: sticky; top: 0; z-index: 30;
            background: var(--crema);
            border-bottom: 1px solid var(--crema-oscuro);
        }
        .site-header .container {
            display: flex; align-items: center; justify-content: space-between;
            gap: 1.5rem; padding: .9rem 0;
        }
        .logo {
            font-family: 'Titan One', sans-serif; text-decoration: none;
            color: var(--cafe); font-size: 1.6rem; line-height: .9; letter-spacing: .02em;
        }
        .logo img { height: 48px; width: auto; }
        .nav { display: flex; gap: 1.6rem; }
        .nav a { text-decoration: none; font-weight: 600; font-size: .95rem; padding: .25rem 0; border-bottom: 2px solid transparent; }
        .nav a:hover, .nav a.active { color: var(--verde); border-bottom-color: var(--verde); }
        .tagline { font-size: .85rem; display: flex; align-items: center; gap: .5rem; max-width: 150px; line-height: 1.2; }

        /* Hero */
        .hero { background: var(--crema); overflow: hidden; }
        .hero .container {
            display: grid; grid-template-columns: 1.1fr 1fr; align-items: center; gap: 2rem;
            padding: 1.5rem 0 4rem;
        }
        .eyebrow {
            display: inline-flex; align-items: center; gap: .5rem;
            color: var(--verde); font-weight: 800; letter-spacing: .14em;
            text-transform: uppercase; font-size: .8rem;
        }
        .hero h1 {
            font-size: clamp(2.6rem, 6vw, 4.6rem);
            text-transform: uppercase; color: var(--cafe);
            margin: .8rem 0 1.2rem;
        }
        .hero p { font-size: 1.05rem; max-width: 40ch; margin: 0 0 1.8rem; }
        .btn {
            display: inline-flex; align-items: center; gap: .6rem;
            background: var(--verde); color: var(--crema-claro);
            border: 0; border-radius: 999px; padding: .9rem 1.6rem;
            font-weight: 800; text-decoration: none; font-size: 1rem;
            transition: background .2s, transform .2s;
        }
        .btn:hover { background: var(--verde-oscuro); transform: translateY(-1px); }
        .btn:disabled { background: var(--verde-claro2); cursor: not-allowed; transform: none; }
        .btn--wa { background: #25D366; color: #fff; }
        .btn--wa:hover { background: #1ebe5a; }

        .hero .container > * { min-width: 0; }
        /* Dog enters from the right edge; .hero's overflow: hidden clips the rear */
        .hero__art { width: 100%; justify-self: start; }
        .hero__art picture { display: block; }
        .hero__art img { display: block; width: 135%; max-width: none; height: auto; }

        /* Menu */
        .menu { padding: 4rem 0 3.5rem; }
        .section-head {
            display: grid; grid-template-columns: 1.2fr 1fr; gap: 2rem; align-items: end;
            margin-bottom: 2.4rem;
        }
        .section-head h2 { font-size: clamp(2rem, 4.2vw, 3.1rem); text-transform: uppercase; margin-top: .6rem; }
        .section-head p { margin: 0; font-size: 1.05rem; justify-self: end; max-width: 36ch; }

        .menu-grid {
            display: grid; grid-template-columns: repeat(4, 1fr); gap: 1.25rem;
        }
        .menu-card {
            background: var(--tone-crema); border-radius: 18px;
            padding: 1.4rem 1.1rem 1.1rem;
            display: flex; flex-direction: column; align-items: center; text-align: center;
            transition: transform .2s, box-shadow .2s;
        }
        .menu-card:hover { transform: translateY(-3px); box-shadow: 0 10px 22px -14px rgba(56,38,5,.5); }
        .menu-grid + .menu-category { margin-top: 2.6rem; }
        .menu-category {
            font-size: clamp(1.3rem, 2.6vw, 1.7rem); text-transform: uppercase; color: var(--verde);
            margin: 0 0 1rem; padding-bottom: .5rem; border-bottom: 2px solid var(--crema-oscuro);
        }
        .menu-card.is-soldout .menu-card__media,
        .menu-card.is-soldout h3,
        .menu-card.is-soldout p,
        .menu-card.is-soldout .price,
        .menu-card.is-soldout .variant__label { opacity: .5; }
        .menu-card.is-soldout .variant__img { filter: grayscale(1); }
        .menu-card.is-soldout .menu-card__media img { filter: grayscale(1); }
        .soldout {
            background: var(--cafe); color: var(--crema-claro); border-radius: 999px;
            padding: .4rem .9rem; font-weight: 800; font-size: .8rem; text-transform: uppercase; letter-spacing: .08em;
        }
        .menu-card.tone-crema  { background: var(--tone-crema); }
        .menu-card.tone-sage   { background: var(--tone-sage); }
        .menu-card.tone-tan    { background: var(--tone-tan); }
        .menu-card.tone-bronze { background: var(--tone-bronze); }
        .menu-card__media { height: 96px; width: 96px; display: grid; place-items: center; margin-bottom: .6rem; }
        .menu-card__media img { height: 100%; width: 100%; object-fit: contain; }
        .cup-icon { width: 80px; height: 80px; color: var(--cafe); }
        .menu-card h3 { font-size: 1.05rem; text-transform: uppercase; letter-spacing: .02em; }
        .menu-card p { margin: .4rem 0 0; font-size: .9rem; min-height: 2.6em; }
        .menu-card__foot {
            margin-top: auto; padding-top: .8rem; width: 100%;
            display: flex; flex-direction: column; align-items: center; gap: .6rem;
        }
        .price { font-weight: 800; font-size: 1.05rem; }
        .variants { list-style: none; margin: 0; padding: 0; width: 100%; display: grid; gap: .7rem; }
        .variant { display: flex; flex-direction: column; align-items: center; gap: .4rem; }
        .variant + .variant { padding-top: .7rem; border-top: 1px dashed var(--crema-oscuro); }
        .variant__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: .2rem .5rem; }
        .variant__label { font-size: .78rem; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; }
        .variant__img { width: 32px; height: 32px; object-fit: contain; }
        .stepper {
            display: inline-flex; align-items: center; gap: .2rem;
            background: var(--crema-claro); border-radius: 999px; padding: .2rem;
        }
        .stepper button {
            width: 32px; height: 32px; border-radius: 50%; border: 0;
            background: var(--verde); color: var(--crema-claro); font-size: 1.1rem; line-height: 1;
        }
        .stepper button:disabled { background: var(--verde-claro2); }
        .stepper span { min-width: 2.2rem; text-align: center; font-weight: 800; }

        /* Feature strip */
        .strip { background: var(--verde); color: var(--crema); position: relative; }
        .strip::before {
            content: ""; position: absolute; left: 0; right: 0; top: -22px; height: 24px;
            background: var(--verde); border-radius: 50% 50% 0 0 / 100% 100% 0 0;
        }
        .strip .container {
            display: grid; grid-template-columns: repeat(3, 1fr) 1fr; align-items: center;
            gap: 1rem; padding: 2.2rem 0;
        }
        .perk { text-align: center; font-weight: 800; font-size: .8rem; letter-spacing: .12em; text-transform: uppercase; }
        .perk svg { width: 32px; height: 32px; margin-bottom: .5rem; }
        .sticker {
            justify-self: end; background: var(--crema); color: var(--cafe);
            border-radius: 48% 52% 45% 55% / 55% 45% 55% 45%;
            padding: 1.1rem 1.6rem; font-family: 'Titan One', sans-serif; font-size: 1.05rem;
            transform: rotate(-4deg); text-align: center; line-height: 1.2;
        }

        /* About */
        .about { padding: 3.5rem 0; background: var(--crema-claro); }
        .about .container { display: grid; grid-template-columns: 1fr 2fr; gap: 2rem; align-items: start; }
        .about h2 { font-size: clamp(1.8rem, 3.6vw, 2.6rem); text-transform: uppercase; }
        .about p { font-size: 1.1rem; margin: 0; max-width: 60ch; }

        /* Footer */
        .site-footer { background: var(--crema); border-top: 1px solid var(--crema-oscuro); padding: 2.4rem 0; }
        .site-footer .container { display: grid; grid-template-columns: 1fr auto 1fr; align-items: center; gap: 1.5rem; }
        .site-footer .logo { font-size: 1.4rem; }
        .socials { display: flex; gap: 1rem; justify-content: center; }
        .socials a {
            width: 40px; height: 40px; border-radius: 50%; display: grid; place-items: center;
            background: var(--verde); color: var(--crema-claro); text-decoration: none;
        }
        .socials svg { width: 18px; height: 18px; }
        .address { justify-self: end; display: flex; gap: .6rem; align-items: center; font-size: .95rem; }
        .address svg { width: 20px; height: 20px; flex-shrink: 0; }
        .address__map { text-decoration: underline; text-underline-offset: 3px; }
        .logo__img--footer { height: 40px; width: auto; }
        .legal-links {
            display: flex; justify-content: center; flex-wrap: wrap; gap: .3rem .6rem;
            margin-top: 1.6rem; font-size: .85rem; color: var(--cafe-claro);
        }
        .legal-links a { text-underline-offset: 3px; }
        .legal-links a:hover { color: var(--verde); }

        /* Legal pages and errors */
        .page { padding: 3rem 0 4rem; }
        .page .container { max-width: 760px; }
        .page h1 { font-size: clamp(2rem, 5vw, 3rem); text-transform: uppercase; margin-bottom: 1.6rem; }
        .page h2 { font-size: 1.3rem; margin: 2rem 0 .6rem; color: var(--verde); }
        .page p, .page li { font-size: 1.02rem; }
        .page ul { padding-left: 1.3rem; }
        .page a:not(.btn) { color: var(--verde); text-underline-offset: 3px; }
        .page--error { text-align: center; padding: 5rem 0; }
        .page--error .error-code { font-family: 'Titan One', 'Nunito', sans-serif; font-size: clamp(4rem, 14vw, 7rem); line-height: 1; color: var(--verde); }

        /* Tarjeta de lealtad (/tarjeta), phone first */
        .card-page .container { max-width: 560px; }
        .card-page h1 { margin-bottom: .6rem; }
        .card-lead { font-size: 1.1rem; margin: 0 0 1.4rem; }
        .card-tabs { display: grid; grid-template-columns: 1fr 1fr; background: var(--crema); border-radius: 999px; padding: .3rem; margin-bottom: 1.4rem; }
        .card-tabs button { border: 0; background: transparent; border-radius: 999px; padding: .7rem .5rem; font-weight: 800; color: var(--cafe); }
        .card-tabs button[aria-selected="true"] { background: var(--verde); color: var(--crema-claro); }
        .card-form { display: grid; gap: .9rem; }
        .card-form label { display: grid; gap: .35rem; font-weight: 700; }
        .card-form input[type="text"], .card-form input[type="tel"], .card-form input[type="password"], .card-form select {
            font: inherit; font-size: 1.05rem; width: 100%; padding: .75rem .9rem;
            border: 1.5px solid var(--crema-oscuro); border-radius: 12px; background: #fff; color: var(--cafe);
        }
        .card-form input:focus, .card-form select:focus { outline: 2px solid var(--verde); outline-offset: 1px; }
        .card-birthday { border: 0; padding: 0; margin: 0; display: grid; grid-template-columns: 1fr 2fr; gap: .6rem; }
        .card-birthday legend { font-weight: 700; margin-bottom: .35rem; padding: 0; }
        .card-check { display: flex !important; grid-template-columns: none; gap: .6rem; align-items: flex-start; font-weight: 400 !important; }
        .card-check input { width: 1.3rem; height: 1.3rem; margin-top: .15rem; flex: none; }
        .card-form .btn { justify-content: center; margin-top: .4rem; }
        .card-hint { font-size: .9rem !important; color: var(--cafe-claro); margin: -.4rem 0 0; }
        .card-error { color: #A12C1F; font-weight: 700; font-size: .95rem !important; margin: -.4rem 0 0; }
        .card-status { background: var(--verde); color: var(--crema-claro); border-radius: 12px; padding: .8rem 1rem; font-weight: 700; }
        .card-box { background: var(--crema); border-radius: 18px; padding: 1.3rem 1.2rem; margin-bottom: 1.1rem; }
        .card-box h2 { margin-top: 0 !important; }
        .card-stamps { list-style: none; padding: 0 !important; margin: .8rem 0; display: grid; grid-template-columns: repeat(5, 1fr); gap: .55rem; }
        .card-stamps li {
            aspect-ratio: 1; border-radius: 50%; display: grid; place-items: center;
            border: 2px dashed var(--cafe-claro2); color: var(--cafe-claro2); font-weight: 800;
        }
        .card-stamps li.is-on { background: var(--verde); border: 2px solid var(--verde); color: var(--crema-claro); }
        .card-coupon { display: flex; justify-content: space-between; gap: 1rem; flex-wrap: wrap; background: var(--crema-claro); border-radius: 12px; padding: .8rem 1rem; margin-bottom: .6rem; }
        .card-coupon span { color: var(--cafe-claro); }
        .card-qr { text-align: center; }
        .card-qr__img { background: #fff; border-radius: 12px; padding: .6rem; width: min(280px, 100%); margin: .6rem auto; }
        .card-qr__img svg { display: block; width: 100%; height: auto; }
        .card-details { text-align: left; margin-top: 1rem; }
        .card-details summary { cursor: pointer; font-weight: 700; color: var(--verde); }
        .card-foot { display: flex; justify-content: space-between; align-items: center; gap: 1rem; margin-top: 1.4rem; }
        .card-link { border: 0; background: none; color: var(--verde); font-weight: 700; text-decoration: underline; text-underline-offset: 3px; padding: 0; }
        /* «Mi tarjeta» as the customer's account (sections, compras, promociones) */
        .card-badge { display: inline-block; background: var(--verde); color: var(--crema-claro); border-radius: 999px; padding: .15rem .7rem; font-size: .8rem; font-weight: 800; vertical-align: middle; margin-left: .3rem; }
        .card-nav { display: flex; gap: .5rem; overflow-x: auto; padding-bottom: .3rem; margin: 0 0 1.1rem; scrollbar-width: none; }
        .card-nav a { flex: none; background: var(--crema); color: var(--cafe) !important; text-decoration: none; border-radius: 999px; padding: .45rem .95rem; font-weight: 800; font-size: .9rem; }
        .card-summary { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: .6rem; margin-bottom: 1.1rem; }
        .card-summary div { background: var(--crema-claro); border: 2px solid var(--crema); border-radius: 16px; padding: .8rem .9rem; display: grid; gap: .1rem; }
        .card-summary strong { font-size: 1.6rem; color: var(--verde); line-height: 1.1; }
        .card-summary span { font-size: .85rem; color: var(--cafe-claro); font-weight: 700; }
        .card-summary .is-owing strong, .card-owe { color: #A12C1F; }
        .card-owe { font-weight: 800; }
        .card-page section[id] { scroll-margin-top: 1rem; }
        .card-wide { width: 100%; justify-content: center; }
        .card-open { display: flex; justify-content: space-between; gap: 1rem; background: var(--crema-claro); border-radius: 12px; padding: .8rem 1rem; margin-bottom: .5rem; color: var(--cafe) !important; text-decoration: none; }
        .card-open span:last-child { font-weight: 800; color: var(--verde); }
        .card-promo { background: var(--crema-claro); border-radius: 14px; padding: .9rem 1rem; margin-bottom: .7rem; }
        .card-promo p { margin: .3rem 0 0; }
        .card-promo__head { display: flex; justify-content: space-between; align-items: flex-start; gap: .6rem; }
        .card-promo__when { font-size: .9rem !important; color: var(--cafe-claro); }
        .card-promo__code { display: flex; flex-wrap: wrap; align-items: center; gap: .4rem 1rem; margin-top: .6rem; border-top: 1px dashed var(--crema-oscuro); padding-top: .6rem; }
        .card-promo__code strong { letter-spacing: .06em; }
        .card-promo__code a { font-weight: 700; }
        .card-tag { flex: none; background: var(--verde); color: var(--crema-claro); border-radius: 999px; padding: .1rem .6rem; font-size: .78rem; font-weight: 800; }
        .card-tag--soft { background: var(--crema); color: var(--cafe); }
        .card-order { border-bottom: 1px dashed var(--crema-oscuro); padding: .7rem 0; }
        .card-order p { margin: .2rem 0 0; }
        .card-order.is-cancelled { opacity: .6; }
        .card-order__head { display: flex; justify-content: space-between; gap: 1rem; font-weight: 700; }
        .card-order__meta { font-size: .88rem !important; color: var(--cafe-claro); }
        .card-pages { display: flex; justify-content: space-between; gap: 1rem; margin-top: .9rem; font-weight: 700; }
        .address__map:hover { color: var(--verde); }
        .hours { display: block; margin-top: .4rem; line-height: 1.4; }

        /* Cart bar + drawer */
        .cart-bar {
            position: fixed; left: 50%; bottom: 1rem; transform: translateX(-50%);
            width: min(560px, 92%); z-index: 40;
            background: var(--verde); color: var(--crema-claro);
            border-radius: 999px; padding: .7rem .7rem .7rem 1.3rem;
            display: flex; align-items: center; justify-content: space-between; gap: 1rem;
            box-shadow: 0 14px 30px -12px rgba(38,68,41,.7);
        }
        .cart-bar__info { font-weight: 800; }
        .cart-bar__info small { display: block; font-weight: 600; opacity: .85; }
        .cart-bar button {
            background: var(--crema); color: var(--cafe); border: 0; border-radius: 999px;
            padding: .75rem 1.2rem; font-weight: 800;
        }

        .drawer { position: fixed; inset: 0; z-index: 50; display: flex; align-items: flex-end; justify-content: center; }
        .drawer__backdrop { position: absolute; inset: 0; background: rgba(56,38,5,.45); }
        .drawer__panel {
            position: relative; background: var(--crema-claro); width: min(560px, 100%);
            max-height: 88vh; overflow: auto; border-radius: 22px 22px 0 0; padding: 1.4rem 1.4rem 1.6rem;
            padding-bottom: calc(1.6rem + env(safe-area-inset-bottom, 0px));
        }
        .drawer__head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem; }
        .drawer__head h3 { font-size: 1.4rem; text-transform: uppercase; }
        .icon-btn { background: none; border: 0; font-size: 1.6rem; color: var(--cafe); line-height: 1; padding: .2rem .4rem; }
        .cart-list { list-style: none; margin: 0 0 1rem; padding: 0; }
        .cart-list li {
            display: grid; grid-template-columns: 1fr auto; gap: .4rem .8rem; align-items: center;
            padding: .8rem 0; border-bottom: 1px dashed var(--crema-oscuro);
        }
        .cart-list .name { font-weight: 800; }
        .cart-list .sub { font-size: .9rem; color: var(--cafe-claro); }
        .empty { text-align: center; padding: 1.5rem 0; color: var(--cafe-claro); }
        .drawer label { display: block; font-weight: 800; font-size: .9rem; margin: .9rem 0 .3rem; }
        .drawer input, .drawer textarea {
            width: 100%; font: inherit; padding: .7rem .9rem; border-radius: 12px;
            border: 1.5px solid var(--crema-oscuro); background: #fff; color: var(--cafe);
        }
        .drawer input:focus, .drawer textarea:focus { outline: none; border-color: var(--verde); }
        .drawer textarea { resize: vertical; min-height: 70px; }
        .drawer__total { display: flex; justify-content: space-between; font-weight: 800; font-size: 1.15rem; margin: 1.2rem 0 .8rem; }
        .drawer .btn { width: 100%; justify-content: center; }
        .drawer__hint { font-size: .8rem; text-align: center; margin: .7rem 0 0; color: var(--cafe-claro); }
        .drawer__promos { list-style: none; margin: 1rem 0 0; padding: 0; font-size: .95rem; }
        .drawer__promos li { display: flex; justify-content: space-between; gap: .75rem; padding: .2rem 0; }
        .drawer__promos li + li { color: var(--verde); font-weight: 700; }
        .drawer__coupon-error { color: #A12C1F; font-size: .88rem; font-weight: 700; margin: .4rem 0 0; }
        .drawer__note { font-size: .85rem; text-align: center; margin: .6rem 0 0; color: var(--cafe-claro); }
        .drawer__error { background: #FBE3DF; color: #A12C1F; border-radius: 12px; padding: .7rem .9rem; font-weight: 700; font-size: .92rem; margin: 0 0 .8rem; }
        .drawer__or { display: flex; align-items: center; gap: .7rem; margin: 1.1rem 0 .8rem; color: var(--cafe-claro); font-size: .8rem; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; }
        .drawer__or::before, .drawer__or::after { content: ""; flex: 1; border-top: 1px dashed var(--crema-oscuro); }
        .drawer__trap { position: absolute !important; left: -9999px; width: 1px; height: 1px; opacity: 0; }
        .drawer__who { background: var(--crema); border-radius: 12px; padding: .7rem .9rem; margin: 0 0 .9rem; }

        /* A customer's own ordering link (/pedir/...) */
        .partner-strip {
            background: var(--crema); color: var(--cafe); border-bottom: 1px solid var(--crema-oscuro);
            padding: .75rem 4%; font-weight: 700; font-size: .95rem; text-align: center;
        }
        .partner-strip a { color: var(--verde); white-space: nowrap; text-underline-offset: 3px; }

        /* Pedido en curso (menu page) and the order's live page (/pedido/...) */
        .order-banner {
            display: flex; justify-content: space-between; align-items: center; gap: 1rem;
            background: var(--verde); color: var(--crema-claro); text-decoration: none;
            padding: .75rem 4%; font-weight: 700;
        }
        .order-banner__go { background: var(--crema); color: var(--cafe); border-radius: 999px; padding: .35rem .9rem; font-weight: 800; flex: none; }
        .order-page .eyebrow { margin: 0 0 .3rem; }
        .order-status h2 { font-size: 1.6rem; color: var(--verde); }
        .order-page[data-status="listo"] .order-status { background: var(--verde); color: var(--crema-claro); }
        .order-page[data-status="listo"] .order-status h2,
        .order-page[data-status="listo"] .order-status .card-hint { color: var(--crema-claro); }
        .order-page[data-status="cancelado"] .order-status h2 { color: #A12C1F; }
        .order-steps { list-style: none; padding: 0 !important; margin: 1rem 0 .6rem; display: grid; grid-template-columns: repeat(3, 1fr); gap: .4rem; counter-reset: step; }
        .order-steps li {
            counter-increment: step; text-align: center; font-weight: 700; font-size: .9rem; opacity: .55;
            display: grid; justify-items: center; gap: .25rem;
        }
        .order-steps li::before {
            content: counter(step); width: 2.2rem; height: 2.2rem; border-radius: 50%; display: grid; place-items: center;
            border: 2px dashed currentColor; font-weight: 800;
        }
        .order-steps li.is-done { opacity: 1; }
        .order-steps li.is-done::before { content: "✓"; border-style: solid; background: var(--crema-claro); color: var(--verde); border-color: var(--crema-claro); }
        .order-page[data-status="nuevo"] .order-steps li.is-done::before,
        .order-page[data-status="entregado"] .order-steps li.is-done::before { background: var(--verde); color: var(--crema-claro); border-color: var(--verde); }
        .order-steps small { font-weight: 600; font-size: .78rem; min-height: 1.1em; }
        .order-live { margin: .2rem 0 0 !important; }
        .order-lines { list-style: none; padding: 0 !important; margin: .6rem 0; }
        .order-lines li { display: flex; justify-content: space-between; gap: 1rem; padding: .55rem 0; border-bottom: 1px dashed var(--crema-oscuro); }
        .order-lines li.is-promo { color: var(--verde); }
        .order-total { display: flex; justify-content: space-between; font-size: 1.15rem; margin: .8rem 0 .4rem; }
        .order-push .btn { width: 100%; justify-content: center; margin-top: .4rem; }
        .order-push .card-link { margin-top: .6rem; }
        .order-push .card-error, .order-push .card-hint { margin-top: .6rem !important; }
        .card-alert-choices { border: 0; padding: 0; margin: .8rem 0 0; display: grid; gap: .55rem; }
        .card-alert-choices legend { font-weight: 700; margin-bottom: .4rem; padding: 0; }
        .card-alert-choices[hidden] { display: none; }
        .order-actions { display: flex; flex-wrap: wrap; gap: .6rem 1.4rem; align-items: center; margin: 1.2rem 0 .8rem; }
        .order-actions a { font-weight: 700; }
        .install-steps ol { padding-left: 1.3rem; }
        .install-steps li { margin-bottom: .45rem; }
        .install-quick { margin-bottom: 1.2rem; }
        .install-quick .btn { width: 100%; justify-content: center; }

        /* Admin live preview label (only rendered by the preview route) */
        .preview-badge {
            position: fixed; top: .75rem; left: 50%; transform: translateX(-50%); z-index: 60;
            background: var(--cafe); color: var(--crema-claro); border-radius: 999px;
            padding: .35rem .9rem; font-size: .8rem; font-weight: 800; pointer-events: none;
        }

        /* Responsive */
        @media (max-width: 980px) {
            .menu-grid { grid-template-columns: repeat(2, 1fr); }
            .section-head { grid-template-columns: 1fr; }
            .section-head p { justify-self: start; }
            .strip .container { grid-template-columns: 1fr 1fr; }
            .sticker { justify-self: center; }
            .about .container { grid-template-columns: 1fr; }
            .site-footer .container { grid-template-columns: 1fr; text-align: center; }
            .address { justify-self: center; }
        }
        @media (max-width: 640px) {
            .hero .container { grid-template-columns: 1fr; text-align: center; }
            .hero p { margin-inline: auto; }
            .hero__art { max-width: 320px; order: -1; justify-self: center; }
            .hero__art img { width: 100%; }
            .nav { display: none; }
            .tagline { display: none; }
            .menu-grid { gap: .9rem; }
            .menu-card { padding: 1rem .7rem .9rem; }
            .menu-card p { font-size: .82rem; }
        }
    </style>
</head>
<body>
    @yield('content')
    @stack('scripts')
</body>
</html>
