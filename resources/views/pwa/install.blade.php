{{-- /instalar: how to add the site to the home screen, so it opens like an app and gets avisos --}}
@extends('layouts.app')

@section('title', 'Instala la app · '.$cafe['name'])
@section('description', 'Agrega '.$cafe['name'].' a la pantalla de inicio de tu celular: pide en un toque y recibe avisos de tu pedido.')

@section('content')
@include('partials.site-header')

<main class="page card-page install-page">
    <div class="container">
        <h1>Instala la app</h1>
        <p class="card-lead">{{ $cafe['name'] }} no se descarga de la tienda: agregas esta página a tu pantalla de inicio y se abre como una app. Así pides en un toque y te llegan los avisos de tu pedido.</p>

        <p class="card-hint">¿Te mandamos una liga para pedir? Ábrela y sigue estos pasos desde esa página: así la app abre directo en tu liga, lista para pedir.</p>

        <p class="card-status" data-installed hidden>Ya la tienes instalada: la estás usando ahora.</p>

        <div class="install-quick" data-quick hidden>
            <button type="button" class="btn" data-install>Instalar ahora</button>
        </div>

        <div class="card-tabs" role="tablist">
            <button type="button" role="tab" data-tab="android" aria-selected="true">Android</button>
            <button type="button" role="tab" data-tab="iphone" aria-selected="false">iPhone</button>
        </div>

        <section class="card-box install-steps" data-panel="android" aria-label="Android">
            <h2>En Android (Chrome)</h2>
            <ol>
                <li>Abre <strong>{{ preg_replace('#^https?://#', '', rtrim(url('/'), '/')) }}</strong> en Chrome.</li>
                <li>Toca el menú <strong>⋮</strong> (arriba a la derecha).</li>
                <li>Elige <strong>Instalar app</strong> o <strong>Agregar a la pantalla principal</strong>.</li>
                <li>Confirma con <strong>Instalar</strong>. El ícono aparece junto a tus otras apps.</li>
            </ol>
            <p class="card-hint">Los avisos en Android funcionan también desde Chrome, sin instalar: al hacer tu pedido toca «Avisarme cuando esté listo» y luego «Permitir».</p>
        </section>

        <section class="card-box install-steps" data-panel="iphone" aria-label="iPhone" hidden>
            <h2>En iPhone (Safari)</h2>
            <ol>
                <li>Abre <strong>{{ preg_replace('#^https?://#', '', rtrim(url('/'), '/')) }}</strong> en <strong>Safari</strong> (desde otra app, toca «Abrir en Safari»).</li>
                <li>Toca <strong>Compartir</strong>: el cuadro con la flecha hacia arriba, abajo en la pantalla.</li>
                <li>Desliza y elige <strong>Agregar a inicio</strong>.</li>
                <li>Toca <strong>Agregar</strong>. Abre {{ $cafe['name'] }} siempre desde ese ícono.</li>
            </ol>
            <p class="card-hint">En iPhone los avisos solo llegan a la app instalada y piden iOS 16.4 o más nuevo. Después de instalarla, abre tu pedido desde el ícono y toca «Avisarme cuando esté listo» y luego «Permitir».</p>
        </section>

        <section class="card-box" aria-labelledby="equipo">
            <h2 id="equipo">Para el equipo de {{ $cafe['name'] }}</h2>
            <p>Instala la app del panel: abre <strong>/admin</strong> en el navegador, entra con tu usuario y agrégalo a la pantalla de inicio con los mismos pasos: queda un ícono de {{ $cafe['name'] }} que abre directo el panel. Toca la campana de arriba y luego «Permitir»: te llega un aviso con cada pedido nuevo. En iPhone hazlo desde ese ícono.</p>
        </section>

        <p><a href="{{ route('home') }}#menu" class="btn">Ver el menú</a></p>
    </div>
</main>

@include('partials.site-footer')
@endsection

@push('scripts')
<script src="{{ asset('assets/js/avisos.js') }}"></script>
<script>
(() => {
    const A = window.ArcanaAvisos;
    const tabs = document.querySelectorAll('[data-tab]');
    const show = name => {
        tabs.forEach(t => t.setAttribute('aria-selected', String(t.dataset.tab === name)));
        document.querySelectorAll('[data-panel]').forEach(p => p.hidden = p.dataset.panel !== name);
    };
    tabs.forEach(t => t.addEventListener('click', () => show(t.dataset.tab)));
    if (A.isIos) show('iphone');

    if (A.isStandalone) document.querySelector('[data-installed]').hidden = false;

    // Android Chrome offers its own install window: show a button for it when it's available
    let prompt = null;
    window.addEventListener('beforeinstallprompt', e => {
        e.preventDefault();
        prompt = e;
        document.querySelector('[data-quick]').hidden = false;
    });
    document.querySelector('[data-install]').addEventListener('click', async () => {
        if (!prompt) return;
        prompt.prompt();
        await prompt.userChoice.catch(() => null);
        prompt = null;
        document.querySelector('[data-quick]').hidden = true;
    });
})();
</script>
@endpush
