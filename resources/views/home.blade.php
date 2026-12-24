@extends('layouts.app')

@php
    // /pedir/{liga}: a customer switched on in Clientes (OnlineOrderController::partner).
    // Only there does the cart offer «Hacer mi pedido»; the public menu offers WhatsApp only.
    $partner ??= null;
    $canOrder = $partner && $cafe['online_orders'] && empty($preview);
@endphp

@if ($partner)
    {{-- Their private link: not indexed, not sent to other sites, installs as its own app --}}
    @section('robots', 'noindex, nofollow')
    @section('og_url', url('/'))
    @section('manifest', route('order.partner.manifest', $partner->order_key))
    @push('head')
        <meta name="referrer" content="no-referrer">
    @endpush
@else
    @push('head')
        <script type="application/ld+json">{!! \App\Support\StructuredData::encode(\App\Support\StructuredData::home($cafe)) !!}</script>
    @endpush
@endif

@section('content')

@include('partials.site-header', ['onHome' => true])

@if ($partner)
    <div class="partner-strip" role="note">
        <span>Hola, {{ \Illuminate\Support\Str::before($partner->name, ' ') }}. Desde aquí haces tu pedido y lo pagas al recogerlo. Agrega esta página a tu pantalla de inicio para pedir en un toque.</span>
        {{-- «Mi tarjeta» needs their celular + NIP: this link never signs anyone in --}}
        <a href="{{ route('card') }}">Mis compras y promociones</a>
    </div>
@endif

{{-- An order placed from this phone that's still open (kept in this phone only, see the cart script) --}}
<a class="order-banner" id="order-banner" href="#" hidden>
    <span>Tu pedido <strong data-banner-code></strong> va en curso</span>
    <span class="order-banner__go">Ver</span>
</a>

{{-- Hero --}}
<section class="hero" id="inicio">
    <div class="container">
        <div>
            <span class="eyebrow">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2c4 3 6 7 6 11a6 6 0 0 1-12 0c0-4 2-8 6-11z"/></svg>
                {{ $cafe['hero_eyebrow'] }}
            </span>
            <h1>{!! nl2br(e($cafe['hero_title']), false) !!}</h1>
            <p>{{ $cafe['hero_text'] }}</p>
            <a href="#menu" class="btn">
                {{ $cafe['hero_button'] }}
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
            </a>
        </div>

        {{-- Hero illustration (editable in /admin; default is the chihuahua with a mug on its head) --}}
        <div class="hero__art" @if (blank($cafe['hero_alt'])) aria-hidden="true" @endif>
            <picture>
                @if ($cafe['hero_webp'])
                    <source srcset="{{ asset($cafe['hero_webp']) }}" type="image/webp">
                @endif
                <img src="{{ asset($cafe['hero_image']) }}" alt="{{ $cafe['hero_alt'] }}"
                     @if ($cafe['hero_size']) width="{{ $cafe['hero_size'][0] }}" height="{{ $cafe['hero_size'][1] }}" @endif
                     loading="eager" fetchpriority="high" decoding="async">
            </picture>
        </div>
    </div>
</section>

{{-- Menu --}}
<section class="menu" id="menu">
    <div class="container">
        <div class="section-head">
            <div>
                @if (filled($cafe['menu_eyebrow']))
                    <span class="eyebrow">{{ $cafe['menu_eyebrow'] }}</span>
                @endif
                <h2>{!! nl2br(e($cafe['menu_title']), false) !!}</h2>
            </div>
            <p>{{ $cafe['menu_text'] }}</p>
        </div>

        @foreach ($cafe['menu_groups'] as $category => $items)
            {{-- Products without a category get no heading --}}
            @if ((string) $category !== '')
                <h3 class="menu-category">{{ $category }}</h3>
            @endif
            <div class="menu-grid">
                @foreach ($items as $item)
                    <article class="menu-card tone-{{ $item['tone'] ?? 'crema' }} @unless ($item['available']) is-soldout @endunless"
                             data-id="{{ $item['id'] }}"
                             data-name="{{ $item['name'] }}">

                        <div class="menu-card__media">
                            @if (!empty($item['image']))
                                <img src="{{ asset($item['image']) }}" alt="{{ $item['name'] }}" loading="lazy">
                            @else
                                <x-cup-icon />
                            @endif
                        </div>

                        <h3>{{ $item['name'] }}</h3>
                        <p>{{ $item['description'] }}</p>

                        <div class="menu-card__foot">
                            {{-- One row per presentación (botella, vaso...), each with its own price and + / − --}}
                            <ul class="variants">
                                @foreach ($item['variants'] as $variant)
                                    <li class="variant"
                                        data-id="{{ $variant['id'] }}"
                                        data-name="{{ $item['name'] }} · {{ $variant['label'] }}"
                                        data-price="{{ $variant['price'] }}">
                                        <div class="variant__head">
                                            @if (!empty($variant['image']))
                                                <img class="variant__img" src="{{ asset($variant['image']) }}" alt="{{ $item['name'] }} · {{ $variant['label'] }}" loading="lazy">
                                            @endif
                                            <span class="variant__label">{{ $variant['label'] }}</span>
                                            <span class="price">{{ $cafe['currency'] }}{{ number_format($variant['price'], fmod($variant['price'], 1) ? 2 : 0) }}</span>
                                        </div>
                                        @if ($item['available'])
                                            <div class="stepper">
                                                <button type="button" data-minus aria-label="Quitar uno" disabled>−</button>
                                                <span data-qty>0</span>
                                                <button type="button" data-plus aria-label="Agregar uno">+</button>
                                            </div>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                            @unless ($item['available'])
                                <span class="soldout">Agotado</span>
                            @endunless
                        </div>
                    </article>
                @endforeach
            </div>
        @endforeach
    </div>
</section>

{{-- Perks strip --}}
<section class="strip">
    <div class="container">
        @if (filled($cafe['perk_1']))
        <div class="perk">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><ellipse cx="12" cy="12" rx="6" ry="8"/><path d="M12 6v12"/></svg>
            {{ $cafe['perk_1'] }}
        </div>
        @endif
        @if (filled($cafe['perk_2']))
        <div class="perk">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M5 19c0-8 6-13 14-14-1 8-6 14-14 14z"/><path d="M5 19l8-8"/></svg>
            {{ $cafe['perk_2'] }}
        </div>
        @endif
        @if (filled($cafe['perk_3']))
        <div class="perk">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/></svg>
            {{ $cafe['perk_3'] }}
        </div>
        @endif
        @if (filled($cafe['sticker']))
            <div class="sticker">{!! nl2br(e($cafe['sticker']), false) !!}</div>
        @endif
    </div>
</section>

{{-- About --}}
<section class="about" id="nosotros">
    <div class="container">
        <h2>Nosotros</h2>
        <p>{{ $cafe['about'] }}</p>
    </div>
</section>

@include('partials.site-footer')

@if (! empty($preview))
    {{-- Shown only inside the admin's Vista previa --}}
    <div class="preview-badge" role="status">Vista previa · sin guardar</div>
@endif

{{-- Floating cart bar --}}
<div class="cart-bar" id="cart-bar" hidden>
    <div class="cart-bar__info">
        <span id="cart-count">0</span> <span id="cart-count-label">artículos</span>
        <small>Total <span data-cart-total>$0</span></small>
    </div>
    <button type="button" id="open-cart">Ver pedido</button>
</div>

{{-- Cart drawer --}}
<div class="drawer" id="cart-drawer" hidden role="dialog" aria-modal="true" aria-labelledby="cart-title">
    <div class="drawer__backdrop" data-close></div>
    <div class="drawer__panel">
        <div class="drawer__head">
            <h3 id="cart-title">Tu pedido</h3>
            <button type="button" class="icon-btn" data-close aria-label="Cerrar">×</button>
        </div>

        <ul class="cart-list" id="cart-list"></ul>

        @if ($partner)
            {{-- Name and phone come from Clientes: nothing to type --}}
            <p class="drawer__who">Pides como <strong>{{ $partner->name }}</strong></p>
            <input id="customer-name" type="hidden" value="{{ $partner->name }}">
            @unless ($cafe['online_orders'])
                <p class="drawer__error" role="status">Por ahora no estamos recibiendo pedidos en línea. Puedes mandarlo por WhatsApp.</p>
            @endunless
        @else
            <label for="customer-name">Nombre</label>
            <input id="customer-name" type="text" maxlength="60" placeholder="¿A nombre de quién?" autocomplete="name">
        @endif

        <label for="customer-notes">Notas</label>
        <textarea id="customer-notes" maxlength="300" placeholder="Sin azúcar, para llevar, etc."></textarea>

        @if ($canOrder)
            <label for="customer-coupon">Cupón (opcional)</label>
            <input id="customer-coupon" type="text" maxlength="30" placeholder="Si tienes un código, escríbelo aquí" autocomplete="off" autocapitalize="characters" spellcheck="false">
            <p class="drawer__coupon-error" id="coupon-error" role="status" hidden></p>

            {{-- Promociones del día y el cupón, calculados en el servidor (OnlineOrderController::quote) --}}
            <ul class="drawer__promos" id="cart-promos" hidden></ul>
        @endif

        <div class="drawer__total">
            <span>Total</span>
            <span data-cart-total>$0</span>
        </div>

        @if ($canOrder)
            <p class="drawer__error" id="order-error" role="alert" hidden></p>
            <button type="button" class="btn" id="place-order" disabled>
                Hacer mi pedido
            </button>
            <p class="drawer__note">Pagas al recogerlo. Sigues tu pedido en vivo y te avisamos cuando esté listo.</p>
            <p class="drawer__or"><span>o si prefieres</span></p>
        @endif

        <button type="button" class="btn btn--wa" id="send-order" disabled>
            Enviar pedido por WhatsApp
        </button>
        <p class="drawer__hint">Se abrirá WhatsApp con tu pedido listo para enviar.</p>
    </div>
</div>

@endsection

@push('scripts')
<script>
(() => {
    @php
        // @json splits its argument at commas, so the array is built here
        $cartConfig = [
            'whatsapp' => $cafe['whatsapp'],
            'name'     => $cafe['name'],
            'currency' => $cafe['currency'],
            'prefix'   => $cafe['order_code_prefix'],
            'timezone' => $cafe['timezone'],
            'alphabet' => \App\Support\OrderCode::ALPHABET,
            'online'   => $canOrder,
            'key'      => $canOrder ? $partner->order_key : null,
            'tracking' => $cafe['online_orders'] && empty($preview),
            'orderUrl' => route('order.store'),
            'quoteUrl' => route('order.quote'),
            'orderPage' => url('/pedido'),
        ];
    @endphp
    const cfg = @json($cartConfig);

    const money = n => cfg.currency + Number(n).toLocaleString('es-MX');
    const cart = new Map(); // presentación id -> { id, name, price, qty }

    const bar        = document.getElementById('cart-bar');
    const drawer     = document.getElementById('cart-drawer');
    const list       = document.getElementById('cart-list');
    const countEl    = document.getElementById('cart-count');
    const countLabel = document.getElementById('cart-count-label');
    const totalEls   = document.querySelectorAll('[data-cart-total]');
    const sendBtn    = document.getElementById('send-order');
    // Only on a customer's own link (never in the admin's Vista previa)
    const placeBtn   = cfg.online ? document.getElementById('place-order') : null;
    const nameInput  = document.getElementById('customer-name');
    const notesInput = document.getElementById('customer-notes');
    const orderError = document.getElementById('order-error');
    const couponInput = document.getElementById('customer-coupon');
    const couponError = document.getElementById('coupon-error');
    const promosList  = document.getElementById('cart-promos');

    const qtyOf = id => cart.get(id)?.qty ?? 0;
    let placing = false;

    function setQty(item, qty) {
        if (qty <= 0) cart.delete(item.id);
        else cart.set(item.id, { ...item, qty });
        render();
    }

    function render() {
        // Steppers of each presentación
        document.querySelectorAll('.menu-card:not(.is-soldout) .variant').forEach(row => {
            const q = qtyOf(row.dataset.id);
            row.querySelector('[data-qty]').textContent = q;
            row.querySelector('[data-minus]').disabled = q === 0;
        });

        // Totals
        let units = 0, total = 0;
        cart.forEach(i => { units += i.qty; total += i.qty * i.price; });

        countEl.textContent = units;
        countLabel.textContent = units === 1 ? 'artículo' : 'artículos';
        totalEls.forEach(el => el.textContent = money(total));
        if (placeBtn) scheduleQuote();
        bar.hidden = units === 0;
        sendBtn.disabled = units === 0;
        if (placeBtn) placeBtn.disabled = units === 0 || placing;

        // Drawer list (DOM APIs, no innerHTML with user data)
        list.replaceChildren();
        if (units === 0) {
            const p = document.createElement('p');
            p.className = 'empty';
            p.textContent = 'Tu pedido está vacío.';
            list.appendChild(p);
            return;
        }
        cart.forEach(i => {
            const li = document.createElement('li');

            const name = document.createElement('div');
            name.className = 'name';
            name.textContent = i.name;

            const sub = document.createElement('div');
            sub.className = 'sub';
            sub.textContent = `${i.qty} × ${money(i.price)} = ${money(i.qty * i.price)}`;

            const left = document.createElement('div');
            left.append(name, sub);

            const right = document.createElement('div');
            right.className = 'stepper';
            const minus = document.createElement('button');
            minus.type = 'button'; minus.textContent = '−'; minus.setAttribute('aria-label', 'Quitar uno');
            minus.addEventListener('click', () => setQty(i, qtyOf(i.id) - 1));
            const q = document.createElement('span');
            q.textContent = i.qty;
            const plus = document.createElement('button');
            plus.type = 'button'; plus.textContent = '+'; plus.setAttribute('aria-label', 'Agregar uno');
            plus.addEventListener('click', () => setQty(i, qtyOf(i.id) + 1));
            right.append(minus, q, plus);

            li.append(left, right);
            list.appendChild(li);
        });
    }

    // Promociones: the server says what the cart costs with today's promos and the cupón.
    // Until it answers (or if it can't), the menu total stays.
    let quoteTimer = null, quoteSeq = 0;
    function scheduleQuote() {
        clearTimeout(quoteTimer);
        quoteTimer = setTimeout(quote, 350);
    }
    async function quote() {
        const seq = ++quoteSeq;
        const coupon = couponInput ? couponInput.value.trim() : '';
        if (cart.size === 0) {
            promosList.hidden = true;
            couponError.hidden = true;
            return;
        }
        try {
            const res = await fetch(cfg.quoteUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({ key: cfg.key, coupon, lines: [...cart.values()].map(i => ({ id: Number(i.id), qty: i.qty })) }),
            });
            if (!res.ok || seq !== quoteSeq) return;
            const data = await res.json();
            promosList.replaceChildren(...(data.discount > 0 ? [['Subtotal', data.subtotal], ...data.discounts.map(d => [d.name, d.amount])] : []).map(([label, amount]) => {
                const li = document.createElement('li');
                const name = document.createElement('span');
                name.textContent = label;
                const value = document.createElement('span');
                value.textContent = amount;
                li.append(name, value);
                return li;
            }));
            promosList.hidden = data.discount <= 0;
            if (data.discount > 0) totalEls.forEach(el => el.textContent = data.total);
            couponError.textContent = coupon !== '' ? (data.coupon_error || '') : '';
            couponError.hidden = !couponError.textContent;
        } catch (e) { /* offline: the menu total stays */ }
    }
    couponInput?.addEventListener('change', () => { if (placeBtn) scheduleQuote(); });

    // «Usar en mi pedido» from Mi tarjeta: /pedir/{liga}?cupon=CODIGO fills the cupón in
    if (couponInput) {
        const fromCard = new URLSearchParams(location.search).get('cupon');
        if (fromCard && /^[A-Za-z0-9_-]{1,30}$/.test(fromCard)) couponInput.value = fromCard.toUpperCase();
    }

    // Wire up each presentación (botella, vaso...) of the menu cards
    document.querySelectorAll('.menu-card:not(.is-soldout) .variant').forEach(row => {
        const item = {
            id: row.dataset.id,
            name: row.dataset.name,
            price: Number(row.dataset.price),
        };
        row.querySelector('[data-plus]').addEventListener('click', () => setQty(item, qtyOf(item.id) + 1));
        row.querySelector('[data-minus]').addEventListener('click', () => setQty(item, qtyOf(item.id) - 1));
    });

    // Drawer open/close
    const openDrawer  = () => { drawer.hidden = false; document.body.style.overflow = 'hidden'; };
    const closeDrawer = () => { drawer.hidden = true;  document.body.style.overflow = ''; };
    document.getElementById('open-cart').addEventListener('click', openDrawer);
    drawer.querySelectorAll('[data-close]').forEach(el => el.addEventListener('click', closeDrawer));
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && !drawer.hidden) closeDrawer(); });

    // Order code (A-1221-7KM) for «Pegar de WhatsApp» in the admin: made here, kept only in
    // memory while the page is open, so sending the same order twice repeats the code and the
    // admin warns about it. Nothing is stored in the browser and nothing goes to the server.
    let orderCode = null;
    function makeOrderCode() {
        let md;
        try {
            const parts = new Intl.DateTimeFormat('en-US', { timeZone: cfg.timezone, month: '2-digit', day: '2-digit' }).formatToParts(new Date());
            md = parts.find(p => p.type === 'month').value + parts.find(p => p.type === 'day').value;
        } catch (e) {
            const d = new Date();
            md = String(d.getMonth() + 1).padStart(2, '0') + String(d.getDate()).padStart(2, '0');
        }
        const bytes = new Uint32Array(3);
        crypto.getRandomValues(bytes);
        const tail = [...bytes].map(b => cfg.alphabet[b % cfg.alphabet.length]).join('');
        return `${cfg.prefix}-${md}-${tail}`;
    }

    // Build WhatsApp message and open it
    sendBtn.addEventListener('click', () => {
        if (cart.size === 0) return;
        orderCode ??= makeOrderCode();

        let total = 0;
        const lines = [];
        cart.forEach(i => {
            total += i.qty * i.price;
            lines.push(`• ${i.qty} x ${i.name} (${money(i.qty * i.price)})`);
        });

        let msg = `Hola ${cfg.name} ☕, quisiera hacer un pedido:\n\n${lines.join('\n')}\n\n*Total: ${money(total)}*\nCódigo de pedido: ${orderCode}`;

        const name = nameInput.value.trim();
        const notes = notesInput.value.trim();
        if (name)  msg += `\n\nNombre: ${name}`;
        if (notes) msg += `\nNotas: ${notes}`;

        window.open(`https://wa.me/${cfg.whatsapp}?text=${encodeURIComponent(msg)}`, '_blank', 'noopener');
    });

    // Pedidos en línea (only on a customer's own link, /pedir/...): the order goes to the café
    // (OnlineOrderController) with the link's key, and the customer follows it at its own page.
    // Prices are taken from the menu on the server, not from here. The orders placed from this
    // phone are remembered in this phone only (localStorage), for the «va en curso» banner.
    const store = {
        get(key, fallback) { try { return JSON.parse(localStorage.getItem(key)) ?? fallback; } catch (e) { return fallback; } },
        set(key, value) { try { localStorage.setItem(key, JSON.stringify(value)); } catch (e) { /* private mode */ } },
    };

    if (placeBtn) {
        const fail = message => {
            orderError.textContent = message;
            orderError.hidden = false;
            orderError.scrollIntoView({ block: 'nearest' });
        };

        placeBtn.addEventListener('click', async () => {
            if (cart.size === 0 || placing) return;
            orderError.hidden = true;

            placing = true;
            placeBtn.disabled = true;
            placeBtn.textContent = 'Enviando…';
            try {
                const res = await fetch(cfg.orderUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify({
                        key: cfg.key,
                        notes: notesInput.value.trim(),
                        coupon: couponInput ? couponInput.value.trim() : '',
                        lines: [...cart.values()].map(i => ({ id: Number(i.id), qty: i.qty })),
                    }),
                });
                let data = {};
                try { data = await res.json(); } catch (e) { /* not JSON */ }
                if (!res.ok) {
                    const first = data.errors ? Object.values(data.errors)[0]?.[0] : null;
                    throw new Error(res.status === 429
                        ? 'Son muchos pedidos seguidos. Espera unos minutos o mándalo por WhatsApp.'
                        : (first || data.message || 'No pudimos recibir tu pedido. Intenta de nuevo o mándalo por WhatsApp.'));
                }
                const list = store.get('arcana.pedidos', []).filter(o => o.token !== data.token);
                list.unshift({ token: data.token, code: data.code, at: Date.now() });
                store.set('arcana.pedidos', list.slice(0, 5));
                cart.clear();
                location.href = data.url;
            } catch (e) {
                fail(e.message || 'Sin conexión. Revisa tu internet e intenta de nuevo.');
                placing = false;
                placeBtn.textContent = 'Hacer mi pedido';
                render();
            }
        });
    }

    // «Tu pedido va en curso»: the newest order placed from this phone in the last 12 hours
    const banner = document.getElementById('order-banner');
    const recent = store.get('arcana.pedidos', []).find(o => o && o.token && /^[A-Za-z0-9]{32,48}$/.test(o.token) && Date.now() - o.at < 12 * 3600 * 1000);
    if (banner && recent && cfg.tracking) {
        banner.href = `${cfg.orderPage}/${recent.token}`;
        banner.querySelector('[data-banner-code]').textContent = recent.code;
        banner.hidden = false;
    }

    render();
})();
</script>
@endpush
