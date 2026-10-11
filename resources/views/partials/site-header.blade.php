{{-- Site header. $onHome: links jump within the page; elsewhere they go back to it. --}}
@php
    $onHome ??= false;
    $base = $onHome ? '' : url('/');
    // Text logo when no image logo is set: "Arcana Brew" -> ARCANA<br>BREW
    $wordmark = collect(explode(' ', mb_strtoupper($cafe['name'])))->map(fn ($w) => e($w))->implode('<br>');
@endphp

{{-- Header --}}
<header class="site-header">
    <div class="container">
        <a href="{{ $base }}#inicio" class="logo">
            @if ($cafe['logo'])
                <img src="{{ asset($cafe['logo']) }}" alt="{{ $cafe['name'] }}"
                     @if ($cafe['logo_size']) width="{{ round(48 * $cafe['logo_size'][0] / $cafe['logo_size'][1]) }}" height="48" @endif>
            @else
                {!! $wordmark !!}
            @endif
        </a>

        <nav class="nav">
            <a href="{{ $base }}#inicio" @if ($onHome) class="active" @endif>Inicio</a>
            <a href="{{ $base }}#menu">Menú</a>
            <a href="{{ $base }}#nosotros">Nosotros</a>
            <a href="{{ $base }}#contacto">Contacto</a>
        </nav>

        <div class="tagline">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M4 9h12v6a4 4 0 0 1-4 4H8a4 4 0 0 1-4-4z"/>
                <path d="M16 11h1.5a2.5 2.5 0 0 1 0 5H16"/>
            </svg>
            {{ $cafe['tagline'] }}
        </div>
    </div>
</header>
