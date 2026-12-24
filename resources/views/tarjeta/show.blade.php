{{-- «Mi tarjeta»: sellos, cupones and the customer's QR (it holds only a random token) --}}
@extends('layouts.app')

@section('title', 'Mi tarjeta · '.$cafe['name'])
@section('robots', 'noindex')

@section('content')
@include('partials.site-header')

@php
    $left = $progress['needed'] - $progress['on_card'];
    $max = \App\Support\Loyalty::freeCoffeeMax();
@endphp

<main class="page card-page">
    <div class="container">
        @if (session('status'))
            <p class="card-status" role="status">{{ session('status') }}</p>
        @endif

        <h1>Mi tarjeta</h1>
        <p class="card-lead">Hola, {{ $customer->name }}.</p>

        {{-- Customers switched on in Clientes also find their link to order here --}}
        @if ($cafe['online_orders'] && $customer->canOrderOnline())
            <p><a href="{{ $customer->orderUrl() }}" class="btn" rel="noreferrer">Hacer un pedido</a></p>
        @endif

        <section class="card-box" aria-labelledby="sellos">
            <h2 id="sellos">{{ $progress['on_card'] }} de {{ $progress['needed'] }} sellos</h2>
            <ol class="card-stamps" aria-hidden="true">
                @for ($i = 1; $i <= $progress['needed']; $i++)
                    <li class="{{ $i <= $progress['on_card'] ? 'is-on' : '' }}">{{ $i }}</li>
                @endfor
            </ol>
            <p>
                @if ($left === 1)
                    Te falta 1 sello para tu café gratis.
                @else
                    Te faltan {{ $left }} sellos para tu café gratis.
                @endif
                @if ($progress['owed'] > 0)
                    Antes, recupera {{ $progress['owed'] === 1 ? '1 sello' : $progress['owed'].' sellos' }} de una tarjeta que ya usaste.
                @endif
            </p>
        </section>

        <section class="card-box" aria-labelledby="cupones">
            <h2 id="cupones">Mis cupones</h2>
            @forelse ($coupons as $coupon)
                <div class="card-coupon">
                    <strong>{{ $coupon->label() }}</strong>
                    <span>{{ $coupon->expiryLabel() }}</span>
                </div>
            @empty
                <p>Todavía no tienes cupones.</p>
            @endforelse
            @if ($coupons->isNotEmpty())
                <p class="card-hint">Muestra tu código al pedir y dinos que quieres usar tu cupón.</p>
            @endif
        </section>

        <section class="card-box card-qr" aria-labelledby="codigo">
            <h2 id="codigo">Mi código</h2>
            <div class="card-qr__img" role="img" aria-label="Código QR de tu tarjeta">{!! $qr !!}</div>
            <p>Muéstralo al pagar para que te pongan tu sello.</p>
            <a href="{{ route('card.qr') }}" class="btn" download>Descargar mi código</a>

            <details class="card-details">
                <summary>Guardarlo en tu celular o en tu cartera digital</summary>
                <p><strong>Android (Google Wallet):</strong> descarga tu código, abre Google Wallet, toca «Agregar a Wallet», luego «Todo lo demás» y elige la foto de tu código. Si tu Wallet no muestra esa opción, guárdalo en tu galería.</p>
                <p><strong>iPhone:</strong> Apple Wallet todavía no deja agregar códigos a mano. Descarga tu código y márcalo como favorito en Fotos, o agrega esta página a tu pantalla de inicio: en Safari toca Compartir y luego «Agregar a inicio».</p>
            </details>
        </section>

        <section class="card-box" aria-labelledby="como">
            <h2 id="como">Cómo funciona</h2>
            <ul>
                @if ($mode === 'drink')
                    <li>Ganas 1 sello por cada bebida que pagas.</li>
                @else
                    <li>Ganas 1 sello por cada compra.</li>
                @endif
                <li>Con {{ $progress['needed'] }} sellos te damos un café gratis{{ $max ? ' (hasta '.\App\Support\OrderTotals::format($max).')' : ', el que tú elijas' }}. Los sellos que sobran pasan a tu siguiente tarjeta.</li>
                <li>El café que te regalamos no suma sello.</li>
                <li>En tu cumpleaños ({{ $customer->birthdayLabel() ?? 'sin fecha' }}) recibes un cupón de café, si ya nos compraste antes. Si la fecha está mal, pide que la corrijan en el mostrador.</li>
                <li>Los cupones no se cambian por dinero.</li>
            </ul>
        </section>

        <div class="card-foot">
            <a href="{{ route('privacy') }}">Aviso de privacidad</a>
            <form method="POST" action="{{ route('card.logout') }}">
                @csrf
                <button type="submit" class="card-link">Salir</button>
            </form>
        </div>
    </div>
</main>

@include('partials.site-footer')
@endsection
