{{-- Site footer: contact, socials, legal links --}}
@php
    // Text logo when no image logo is set: "Arcana Brew" -> ARCANA<br>BREW
    $wordmark = collect(explode(' ', mb_strtoupper($cafe['name'])))->map(fn ($w) => e($w))->implode('<br>');
@endphp

{{-- Footer / contact --}}
<footer class="site-footer" id="contacto">
    <div class="container">
        <div class="logo">
            @if ($cafe['logo'])
                <img src="{{ asset($cafe['logo']) }}" alt="{{ $cafe['name'] }}" class="logo__img--footer"
                     @if ($cafe['logo_size']) width="{{ round(40 * $cafe['logo_size'][0] / $cafe['logo_size'][1]) }}" height="40" @endif>
            @else
                {!! $wordmark !!}
            @endif
        </div>

        <div class="socials">
            @if ($cafe['socials']['instagram'])
            <a href="{{ $cafe['socials']['instagram'] }}" target="_blank" rel="noopener" aria-label="Instagram">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r=".6" fill="currentColor"/></svg>
            </a>
            @endif
            @if ($cafe['socials']['facebook'])
            <a href="{{ $cafe['socials']['facebook'] }}" target="_blank" rel="noopener" aria-label="Facebook">
                <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M14 8h3V4h-3a4 4 0 0 0-4 4v2H7v4h3v8h4v-8h3l1-4h-4V8z"/></svg>
            </a>
            @endif
            @if ($cafe['socials']['tiktok'])
            <a href="{{ $cafe['socials']['tiktok'] }}" target="_blank" rel="noopener" aria-label="TikTok">
                <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M16 3c.3 2.6 2 4.6 5 4.8v3.4c-1.8 0-3.4-.6-5-1.6V16a6 6 0 1 1-6-6h.6v3.5a2.5 2.5 0 1 0 1.9 2.4V3H16z"/></svg>
            </a>
            @endif
        </div>

        <div class="address">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>
            <div>
                @if (filled($cafe['maps_url']))
                    <a href="{{ $cafe['maps_url'] }}" target="_blank" rel="noopener" class="address__map">{{ $cafe['address'] }}</a><br>
                @else
                    {{ $cafe['address'] }}<br>
                @endif
                <small>{{ $cafe['address_note'] }}</small>
                @if (filled($cafe['hours']))
                    <small class="hours">{!! nl2br(e($cafe['hours']), false) !!}</small>
                @endif
            </div>
        </div>
    </div>
    <nav class="legal-links container" aria-label="Información legal">
        <a href="{{ route('card') }}">Mi tarjeta</a>
        <span aria-hidden="true">·</span>
        <a href="{{ route('install') }}">Instalar la app</a>
        <span aria-hidden="true">·</span>
        <a href="{{ route('privacy') }}">Aviso de privacidad</a>
        <span aria-hidden="true">·</span>
        <a href="{{ route('terms') }}">Términos y condiciones</a>
    </nav>
</footer>
