{{--
    «Mi tarjeta»: the customer's account (CardController::show). Sellos, cupones and the QR (it
    holds only a random token); their purchases; the promotions marked for them; avisos
    (purchases, free coffee and promotions, each with its own switch).
    Socios (Customer::isPartner(), «Puede pedir en línea» in Clientes) also order from here.
--}}
@extends('layouts.app')

@section('title', 'Mi tarjeta · '.$cafe['name'])
@section('robots', 'noindex')
@section('manifest', route('card.manifest'))

@section('content')
@include('partials.site-header')

@php
    $left = $progress['needed'] - $progress['on_card'];
    $max = \App\Support\Loyalty::freeCoffeeMax();
    $money = fn ($amount) => \App\Support\OrderTotals::format($amount);
    $balance = \App\Support\OrderTotals::cents($customer->balance);
    $canOrder = $partner && $cafe['online_orders'];
@endphp

<main class="page card-page">
    <div class="container">
        @if (session('status'))
            <p class="card-status" role="status">{{ session('status') }}</p>
        @endif

        <h1>Mi tarjeta</h1>
        <p class="card-lead">
            Hola, {{ $customer->name }}.
            @if ($partner)
                <span class="card-badge">Socio</span>
            @endif
        </p>

        <nav class="card-nav" aria-label="Secciones de mi tarjeta">
            @if ($partner)
                <a href="#pedir">Pedir</a>
            @endif
            <a href="#sellos">Sellos</a>
            <a href="#compras">Mis compras</a>
            <a href="#promos">Promociones</a>
            @if ($pushKey)
                <a href="#avisos">Avisos</a>
            @endif
            <a href="#codigo">Mi código</a>
        </nav>

        <div class="card-summary">
            <div>
                <strong>{{ $left }}</strong>
                <span>{{ $mode === 'drink' ? ($left === 1 ? 'bebida' : 'bebidas') : ($left === 1 ? 'compra' : 'compras') }} para tu café gratis</span>
            </div>
            <div>
                <strong>{{ $purchases }}</strong>
                <span>{{ $purchases === 1 ? 'compra' : 'compras' }} en total</span>
            </div>
            @if ($balance > 0)
                <div class="is-owing">
                    <strong>{{ $money($customer->balance) }}</strong>
                    <span>por pagar</span>
                </div>
            @elseif ($balance < 0)
                <div>
                    <strong>{{ $money(-$balance / 100) }}</strong>
                    <span>a tu favor</span>
                </div>
            @endif
        </div>

        {{-- Socios: their link opens the menu with «Hacer mi pedido» --}}
        @if ($partner)
            <section class="card-box" id="pedir" aria-labelledby="pedir-titulo">
                <h2 id="pedir-titulo">Pedir</h2>
                @if ($canOrder)
                    <p>Elige en el menú, pide y lo pagas al recogerlo. Sigues tu pedido en vivo.</p>
                    <a href="{{ $customer->orderUrl() }}" class="btn card-wide" rel="noreferrer">Hacer un pedido</a>
                @else
                    <p>Por ahora no estamos recibiendo pedidos en línea. Puedes mandarlo por WhatsApp.</p>
                @endif
            </section>
        @endif

        @if ($openOrders->isNotEmpty())
            <section class="card-box" aria-labelledby="en-curso">
                <h2 id="en-curso">{{ $openOrders->count() === 1 ? 'Tu pedido en curso' : 'Tus pedidos en curso' }}</h2>
                @foreach ($openOrders as $open)
                    <a class="card-open" href="{{ $open->trackingUrl() }}">
                        <span><strong>{{ $open->code }}</strong> · {{ \App\Models\Order::CUSTOMER_STATUSES[$open->status] ?? $open->status }}</span>
                        <span>Ver</span>
                    </a>
                @endforeach
            </section>
        @endif

        <section class="card-box" id="sellos" aria-labelledby="sellos-titulo">
            <h2 id="sellos-titulo">{{ $progress['on_card'] }} de {{ $progress['needed'] }} sellos</h2>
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

        <section class="card-box" id="promos" aria-labelledby="promos-titulo">
            <h2 id="promos-titulo">Promociones</h2>
            @forelse ($promos as $promo)
                @php
                    $status = $promo->status();
                    $online = $canOrder && $promo->appliesOn('online');
                @endphp
                <article class="card-promo">
                    <div class="card-promo__head">
                        <strong>{{ $promo->name }}</strong>
                        @if ($status === 'now')
                            <span class="card-tag">Aplica ahora</span>
                        @elseif ($status === 'today')
                            <span class="card-tag card-tag--soft">Hoy</span>
                        @endif
                    </div>
                    <p>{{ $promo->summary() }} · {{ $promo->itemsLabel() }}</p>
                    <p class="card-promo__when">{{ $promo->whenLabel() }}</p>
                    <p class="card-promo__when">
                        {{ \App\Models\Promotion::CUSTOMER_CHANNELS[$promo->channel] ?? '' }}@if ($promo->min_total). Pedido mínimo {{ $money($promo->min_total) }}@endif.
                    </p>
                    @if ($promo->isCoupon())
                        <div class="card-promo__code">
                            <span>Código <strong data-code>{{ $promo->code }}</strong></span>
                            <button type="button" class="card-link" data-copy="{{ $promo->code }}">Copiar</button>
                            @if ($online)
                                <a href="{{ $customer->orderUrl() }}?cupon={{ urlencode($promo->code) }}" rel="noreferrer">Usar en mi pedido</a>
                            @endif
                        </div>
                    @elseif ($online)
                        <p class="card-hint">Se aplica sola en tu pedido.</p>
                    @endif
                </article>
            @empty
                <p>Por ahora no hay promociones para ti.@if ($pushKey) Activa los avisos y te contamos cuando haya.@endif</p>
            @endforelse
        </section>

        <section class="card-box" id="compras" aria-labelledby="compras-titulo">
            <h2 id="compras-titulo">Mis compras</h2>
            @if ($balance > 0)
                <p class="card-owe">Tienes {{ $money($customer->balance) }} por pagar.</p>
            @elseif ($balance < 0)
                <p>Tienes {{ $money(-$balance / 100) }} a tu favor para tu siguiente compra.</p>
            @endif
            @forelse ($orders as $order)
                <div class="card-order {{ $order->status === 'cancelado' ? 'is-cancelled' : '' }}">
                    <div class="card-order__head">
                        <span>{{ $order->created_at->locale('es')->isoFormat('D MMM YYYY · h:mm a') }}</span>
                        <strong>{{ $money($order->total) }}</strong>
                    </div>
                    <p>{{ $order->summary() ?: 'Sin productos' }}</p>
                    @php
                        $meta = [$order->code, \App\Models\Order::CUSTOMER_STATUSES[$order->status] ?? $order->status];
                        if ($order->status === 'entregado') {
                            $meta[] = $order->paymentLabel();
                        }
                        if ($order->stamps_count > 0) {
                            $meta[] = '+'.$order->stamps_count.' '.($order->stamps_count === 1 ? 'sello' : 'sellos');
                        }
                    @endphp
                    <p class="card-order__meta">
                        {{ implode(' · ', $meta) }}@if ($order->trackingUrl() && $order->isOpen()) · <a href="{{ $order->trackingUrl() }}">Ver en vivo</a>@endif
                    </p>
                </div>
            @empty
                <p>Aún no hay compras a tu nombre. Cuando nos compres, aquí las verás.</p>
            @endforelse
            @if ($orders->hasPages())
                <div class="card-pages">
                    @if ($orders->previousPageUrl())
                        <a href="{{ $orders->previousPageUrl() }}">Más recientes</a>
                    @endif
                    @if ($orders->nextPageUrl())
                        <a href="{{ $orders->nextPageUrl() }}">Anteriores</a>
                    @endif
                </div>
            @endif
        </section>

        @if ($pushKey)
            <section class="card-box order-push" id="avisos" aria-labelledby="avisos-titulo" data-alerts>
                <h2 id="avisos-titulo">Avisos</h2>
                <p data-alerts-text>Te avisamos en este celular cuando registremos una compra en tu tarjeta, cuando tu café gratis esté listo, en tu cumpleaños y cuando haya una promoción para ti.</p>
                <button type="button" class="btn" data-alerts-on>Activar avisos</button>
                <fieldset class="card-alert-choices" data-alerts-choices hidden>
                    <legend>Avisarme de</legend>
                    <label class="card-check">
                        <input type="checkbox" data-alerts-choice="purchases" @checked($alertChoices['purchases'])>
                        <span>Mis compras, mi café gratis y mi cumpleaños</span>
                    </label>
                    <label class="card-check">
                        <input type="checkbox" data-alerts-choice="promos" @checked($alertChoices['promos'])>
                        <span>Promociones</span>
                    </label>
                </fieldset>
                <button type="button" class="card-link" data-alerts-off hidden>Ya no avisarme en este celular</button>
                <p class="card-error" data-alerts-error hidden></p>
                <p class="card-hint" data-alerts-install hidden>
                    En iPhone los avisos solo llegan a la app: agrega esta página a tu pantalla de inicio (Compartir › «Agregar a inicio») y ábrela desde ahí.
                    <a href="{{ route('install') }}">Ver cómo</a>.
                </p>
            </section>
        @endif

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

@push('scripts')
<script src="{{ asset('assets/js/avisos.js') }}"></script>
<script>
(() => {
    @php
        // @json splits its argument at commas, so the array is built here
        $cardConfig = [
            'pushKey' => $pushKey,
            'csrf' => csrf_token(),
            'onUrl' => route('card.alerts'),
            'offUrl' => route('card.alerts.off'),
            'choicesUrl' => route('card.alerts.choices'),
            'phones' => $alertPhones,
        ];
    @endphp
    const cfg = @json($cardConfig);

    // Copiar el código de un cupón
    document.querySelectorAll('[data-copy]').forEach(btn => btn.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(btn.dataset.copy);
            btn.textContent = 'Copiado';
            setTimeout(() => { btn.textContent = 'Copiar'; }, 2000);
        } catch (e) {
            btn.hidden = true; // the code stays on screen to write it by hand
        }
    }));

    // Avisos on this phone: purchases, free coffee and promotions (each can be switched off)
    const box = document.querySelector('[data-alerts]');
    if (!box || !cfg.pushKey || !window.ArcanaAvisos) return;
    const A = window.ArcanaAvisos;
    const on = box.querySelector('[data-alerts-on]'), off = box.querySelector('[data-alerts-off]');
    const text = box.querySelector('[data-alerts-text]'), error = box.querySelector('[data-alerts-error]');
    const headers = { 'X-CSRF-TOKEN': cfg.csrf };

    const choices = box.querySelector('[data-alerts-choices]');
    const showOn = yes => {
        on.hidden = yes;
        off.hidden = !yes;
        choices.hidden = !yes;
        text.textContent = yes
            ? 'Listo: te avisamos en este celular de lo que elijas aquí.'
            : 'Te avisamos en este celular cuando registremos una compra en tu tarjeta, cuando tu café gratis esté listo, en tu cumpleaños y cuando haya una promoción para ti.';
    };

    choices.querySelectorAll('[data-alerts-choice]').forEach(input => input.addEventListener('change', async () => {
        error.hidden = true;
        input.disabled = true;
        try {
            await A.post(cfg.choicesUrl, { [input.dataset.alertsChoice]: input.checked }, headers);
        } catch (e) {
            input.checked = !input.checked;
            error.textContent = e.message;
            error.hidden = false;
        }
        input.disabled = false;
    }));

    async function hash(text) {
        if (!window.crypto?.subtle) return null;
        const bytes = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(text));
        return [...new Uint8Array(bytes)].map(b => b.toString(16).padStart(2, '0')).join('');
    }

    (async () => {
        if (!A.supported) {
            on.hidden = true;
            if (A.needsInstall) box.querySelector('[data-alerts-install]').hidden = false;
            else text.textContent = 'Este navegador no recibe avisos. Revisa esta página de vez en cuando.';
            return;
        }
        const sub = await A.current().catch(() => null);
        showOn(!!sub && cfg.phones.includes(await hash(sub.endpoint)));
    })();

    on.addEventListener('click', async () => {
        error.hidden = true;
        on.disabled = true;
        try {
            const subscription = await A.subscribe(cfg.pushKey);
            await A.post(cfg.onUrl, { subscription }, headers);
            showOn(true);
        } catch (e) {
            error.textContent = e.message;
            error.hidden = false;
        }
        on.disabled = false;
    });
    off.addEventListener('click', async () => {
        const sub = await A.current().catch(() => null);
        if (sub) await A.post(cfg.offUrl, { endpoint: sub.endpoint }, headers).catch(() => {});
        showOn(false);
    });
})();
</script>
@endpush
