{{-- An online order, live: /pedido/{token}. No session, no cookie; the secret address is the key. --}}
@extends('layouts.app')

@section('title', 'Pedido '.$order->code.' · '.$cafe['name'])
@section('robots', 'noindex')

@section('content')
@include('partials.site-header')

@php
    $steps = ['nuevo' => 'Recibido', 'listo' => 'Listo', 'entregado' => 'Entregado'];
@endphp

<main class="page card-page order-page" id="order" data-status="{{ $state['status'] }}">
    <div class="container">
        <p class="eyebrow">Tu pedido</p>
        <h1>{{ $order->code }}</h1>
        <p class="card-lead">A nombre de {{ $state['name'] }}.</p>

        <section class="card-box order-status" aria-live="polite">
            <h2 data-status-label>{{ $state['status_label'] }}</h2>
            <p data-status-text></p>
            <ol class="order-steps" data-steps>
                @foreach ($steps as $key => $label)
                    <li data-step="{{ $key }}"><span>{{ $label }}</span> <small data-time="{{ $key }}"></small></li>
                @endforeach
            </ol>
            <p class="card-hint order-live" data-live>Esta página se actualiza sola.</p>
        </section>

        <section class="card-box order-push" data-push hidden aria-labelledby="avisos">
            <h2 id="avisos">Avisos en tu celular</h2>
            <p data-push-text>Te mandamos un aviso cuando tu pedido esté listo, aunque cierres esta página.</p>
            <button type="button" class="btn" data-push-on>Avisarme cuando esté listo</button>
            <button type="button" class="card-link" data-push-off hidden>Ya no avisarme</button>
            <p class="card-error" data-push-error hidden></p>
            <p class="card-hint" data-push-install hidden>
                En iPhone los avisos solo llegan a la app: <a href="{{ route('install') }}">agrega la página a tu pantalla de inicio</a> y ábrela desde ahí.
            </p>
        </section>

        <section class="card-box" aria-labelledby="productos">
            <h2 id="productos">Lo que pediste</h2>
            <ul class="order-lines" data-items>
                @foreach ($state['items'] as $item)
                    <li><span>{{ $item['qty'] }} × {{ $item['name'] }}@if ($item['label'] !== '') · {{ $item['label'] }}@endif</span><strong>{{ $item['total'] }}</strong></li>
                @endforeach
                @foreach ($state['discounts'] as $discount)
                    <li class="is-promo"><span>{{ $discount['name'] }}</span><strong>{{ $discount['amount'] }}</strong></li>
                @endforeach
            </ul>
            <p class="order-total"><span>Total</span> <strong data-total>{{ $state['total'] }}</strong></p>
            <p class="card-hint" data-pay>Pagas al recogerlo, en efectivo o por transferencia.</p>
        </section>

        <p class="card-error" data-error hidden></p>

        <div class="order-actions">
            <button type="button" class="card-link" data-cancel @unless ($state['can_cancel']) hidden @endunless>Cancelar mi pedido</button>
            <a href="{{ route('home') }}#menu">Volver al menú</a>
            <a href="{{ route('install') }}">Instalar la app</a>
        </div>
        <p class="card-hint">Guarda esta página: con ella sigues tu pedido. Si tienes dudas, escríbenos por <a href="https://wa.me/{{ $cafe['whatsapp'] }}" target="_blank" rel="noopener">WhatsApp</a> con tu código.</p>
    </div>
</main>

@include('partials.site-footer')
@endsection

@push('scripts')
<script src="{{ asset('assets/js/avisos.js') }}"></script>
<script>
(() => {
    @php
        $pageConfig = [
            'state' => $state,
            'statusUrl' => route('order.status', $order->public_token),
            'cancelUrl' => route('order.cancel', $order->public_token),
            'subscribeUrl' => route('order.subscribe', $order->public_token),
            'unsubscribeUrl' => route('order.unsubscribe', $order->public_token),
            'token' => $order->public_token,
            'pushKey' => $pushKey,
            'poll' => max(3, $pollSeconds) * 1000,
        ];
    @endphp
    const cfg = @json($pageConfig);
    const A = window.ArcanaAvisos;
    const $ = sel => document.querySelector(sel);
    const page = $('#order');

    const TEXT = {
        nuevo: 'Ya lo recibimos. Te avisamos cuando esté listo.',
        listo: '¡Ya está listo! Pasa por él cuando quieras.',
        entregado: 'Entregado. ¡Gracias por tu compra!',
        cancelado: 'Este pedido se canceló.',
    };
    const ORDER = ['nuevo', 'listo', 'entregado'];

    let state = cfg.state;

    function render() {
        page.dataset.status = state.status;
        $('[data-status-label]').textContent = state.status_label;
        $('[data-status-text]').textContent = state.status === 'cancelado' && state.cancel_reason
            ? `${TEXT.cancelado} Motivo: ${state.cancel_reason}`
            : TEXT[state.status] || '';

        const reached = ORDER.indexOf(state.status);
        document.querySelectorAll('[data-step]').forEach(li => {
            const i = ORDER.indexOf(li.dataset.step);
            li.classList.toggle('is-done', state.status !== 'cancelado' && i <= reached);
            li.classList.toggle('is-current', i === reached);
        });
        document.querySelectorAll('[data-time]').forEach(el => el.textContent = state.times[el.dataset.time] || '');
        $('[data-steps]').hidden = state.status === 'cancelado';

        const list = $('[data-items]');
        list.replaceChildren(...state.items.map(item => {
            const li = document.createElement('li');
            const name = document.createElement('span');
            name.textContent = `${item.qty} × ${item.name}${item.label ? ' · ' + item.label : ''}`;
            const total = document.createElement('strong');
            total.textContent = item.total;
            li.append(name, total);
            return li;
        }), ...(state.discounts || []).map(promo => {
            const li = document.createElement('li');
            li.className = 'is-promo';
            const name = document.createElement('span');
            name.textContent = promo.name;
            const amount = document.createElement('strong');
            amount.textContent = promo.amount;
            li.append(name, amount);
            return li;
        }));
        $('[data-total]').textContent = state.total;
        $('[data-pay]').textContent = state.paid ? 'Ya está pagado.' : 'Pagas al recogerlo, en efectivo o por transferencia.';
        $('[data-cancel]').hidden = !state.can_cancel;
        $('[data-live]').hidden = !state.open;
        if (!state.open) $('[data-push]').hidden = true;
        remember();
    }

    // The menu page shows a «Tu pedido» link while the order is open (this phone only)
    function remember() {
        try {
            const key = 'arcana.pedidos';
            const list = JSON.parse(localStorage.getItem(key) || '[]').filter(o => o.token !== cfg.token);
            if (state.open) list.unshift({ token: cfg.token, code: state.code, at: Date.now() });
            localStorage.setItem(key, JSON.stringify(list.slice(0, 5)));
        } catch (e) { /* private mode */ }
    }

    // Live updates: ask every few seconds while the page is on screen and the order is open
    let timer = null;
    async function refresh() {
        try {
            const res = await fetch(cfg.statusUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (res.ok) {
                const next = await res.json();
                if (next.version !== state.version || next.status !== state.status) {
                    state = next;
                    render();
                }
                $('[data-error]').hidden = true;
            }
        } catch (e) { /* offline for a moment: try again on the next round */ }
        schedule();
    }
    function schedule() {
        clearTimeout(timer);
        if (state.open && document.visibilityState === 'visible') timer = setTimeout(refresh, cfg.poll);
    }
    document.addEventListener('visibilitychange', () => document.visibilityState === 'visible' ? refresh() : clearTimeout(timer));
    // An aviso arrived while the page is open: refresh now
    navigator.serviceWorker?.addEventListener('message', e => { if (e.data?.type === 'arcana-push') refresh(); });

    $('[data-cancel]').addEventListener('click', async () => {
        if (!confirm('¿Cancelar tu pedido ' + state.code + '?')) return;
        try {
            state = await A.post(cfg.cancelUrl, {});
            render();
        } catch (e) {
            const err = $('[data-error]');
            err.textContent = e.message;
            err.hidden = false;
            refresh();
        }
    });

    // Avisos
    async function setupPush() {
        const box = $('[data-push]');
        if (!cfg.pushKey || !state.open) return;
        box.hidden = false;
        const on = $('[data-push-on]'), off = $('[data-push-off]'), text = $('[data-push-text]'), error = $('[data-push-error]');

        const showOn = yes => {
            on.hidden = yes;
            off.hidden = !yes;
            text.textContent = yes
                ? 'Listo: te avisamos en este celular cuando tu pedido cambie.'
                : 'Te mandamos un aviso cuando tu pedido esté listo, aunque cierres esta página.';
        };

        if (!A.supported) {
            on.hidden = true;
            if (A.needsInstall) $('[data-push-install]').hidden = false;
            else text.textContent = 'Este navegador no recibe avisos. Deja esta página abierta: se actualiza sola.';
            return;
        }
        showOn(!!(await A.current()) && localStorage.getItem('arcana.avisos.' + cfg.token) === '1');

        on.addEventListener('click', async () => {
            error.hidden = true;
            on.disabled = true;
            try {
                const subscription = await A.subscribe(cfg.pushKey);
                await A.post(cfg.subscribeUrl, { subscription });
                try { localStorage.setItem('arcana.avisos.' + cfg.token, '1'); } catch (e) {}
                showOn(true);
            } catch (e) {
                error.textContent = e.message;
                error.hidden = false;
            }
            on.disabled = false;
        });
        off.addEventListener('click', async () => {
            const sub = await A.current();
            if (sub) await A.post(cfg.unsubscribeUrl, { endpoint: sub.endpoint }).catch(() => {});
            try { localStorage.removeItem('arcana.avisos.' + cfg.token); } catch (e) {}
            showOn(false);
        });
    }

    render();
    schedule();
    setupPush();
})();
</script>
@endpush
