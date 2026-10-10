<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $cafe['site_title'] }}</title>
    <meta name="description" content="{{ $cafe['about'] }}">
    <meta name="theme-color" content="{{ $cafe['colors']['verde'] }}">
    @if ($cafe['favicon'])
        <link rel="icon" href="{{ asset($cafe['favicon']) }}">
    @endif

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Titan+One&family=Nunito:wght@400;600;700;800&display=swap" rel="stylesheet">

    <style>
        :root {
            {{-- Palette is editable in /admin; defaults live in App\Support\CafeSettings::COLORS --}}
            @foreach ($cafe['colors'] as $var => $hex)
            --{{ $var }}: {{ $hex }};
            @endforeach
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
