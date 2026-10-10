@extends('layouts.app')

@section('content')

@php
    // Text logo when no image logo is set: "Arcana Brew" -> ARCANA<br>BREW
    $wordmark = collect(explode(' ', mb_strtoupper($cafe['name'])))->map(fn ($w) => e($w))->implode('<br>');
@endphp

{{-- Header --}}
<header class="site-header">
    <div class="container">
        <a href="#inicio" class="logo">
            @if ($cafe['logo'])
                <img src="{{ asset($cafe['logo']) }}" alt="{{ $cafe['name'] }}">
            @else
                {!! $wordmark !!}
            @endif
        </a>

        <nav class="nav">
            <a href="#inicio" class="active">Inicio</a>
            <a href="#menu">Menú</a>
            <a href="#nosotros">Nosotros</a>
            <a href="#contacto">Contacto</a>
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
        <div class="hero__art" aria-hidden="true">
            <img src="{{ asset($cafe['hero_image']) }}" alt="" loading="eager">
        </div>
    </div>
</section>

{{-- Menu --}}
<section class="menu" id="menu">
    <div class="container">
        <div class="section-head">
            <div>
                <span class="eyebrow">Nuestro menú</span>
                <h2>Café, siempre<br>una buena idea</h2>
            </div>
            <p>Desde clásicos hasta especialidades, tenemos algo para cada gusto.</p>
        </div>

        <div class="menu-grid">
            @foreach ($cafe['menu'] as $item)
                <article class="menu-card tone-{{ $item['tone'] ?? 'crema' }}"
                         data-id="{{ $item['id'] }}"
                         data-name="{{ $item['name'] }}"
                         data-price="{{ $item['price'] }}">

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
                        <span class="price">{{ $cafe['currency'] }}{{ number_format($item['price'], fmod($item['price'], 1) ? 2 : 0) }}</span>
                        <div class="stepper">
                            <button type="button" data-minus aria-label="Quitar uno" disabled>−</button>
                            <span data-qty>0</span>
                            <button type="button" data-plus aria-label="Agregar uno">+</button>
                        </div>
                    </div>
                </article>
            @endforeach
        </div>
    </div>
</section>

{{-- Perks strip --}}
<section class="strip">
    <div class="container">
        <div class="perk">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><ellipse cx="12" cy="12" rx="6" ry="8"/><path d="M12 6v12"/></svg>
            Café de especialidad
        </div>
        <div class="perk">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M5 19c0-8 6-13 14-14-1 8-6 14-14 14z"/><path d="M5 19l8-8"/></svg>
            Ingredientes de calidad
        </div>
        <div class="perk">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/></svg>
            Hecho con pasión
        </div>
        <div class="sticker">Nos vemos<br>en una taza</div>
    </div>
</section>

{{-- About --}}
<section class="about" id="nosotros">
    <div class="container">
        <h2>Nosotros</h2>
        <p>{{ $cafe['about'] }}</p>
    </div>
</section>

{{-- Footer / contact --}}
<footer class="site-footer" id="contacto">
    <div class="container">
        <div class="logo">
            @if ($cafe['logo'])
                <img src="{{ asset($cafe['logo']) }}" alt="{{ $cafe['name'] }}" style="height:40px">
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
                {{ $cafe['address'] }}<br>
                <small>{{ $cafe['address_note'] }}</small>
            </div>
        </div>
    </div>
</footer>

@if (! empty($preview))
    {{-- Shown only inside the admin's Vista previa --}}
    <div class="preview-badge" role="status">Vista previa · sin guardar</div>
@endif

{{-- Floating cart bar --}}
<div class="cart-bar" id="cart-bar" hidden>
    <div class="cart-bar__info">
        <span id="cart-count">0</span> artículos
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

        <label for="customer-name">Nombre</label>
        <input id="customer-name" type="text" maxlength="60" placeholder="¿A nombre de quién?">

        <label for="customer-notes">Notas</label>
        <textarea id="customer-notes" maxlength="300" placeholder="Sin azúcar, para llevar, etc."></textarea>

        <div class="drawer__total">
            <span>Total</span>
            <span data-cart-total>$0</span>
        </div>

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
    const cfg = @json(['whatsapp' => $cafe['whatsapp'], 'name' => $cafe['name'], 'currency' => $cafe['currency']]);

    const money = n => cfg.currency + Number(n).toLocaleString('es-MX');
    const cart = new Map(); // id -> { id, name, price, qty }

    const bar        = document.getElementById('cart-bar');
    const drawer     = document.getElementById('cart-drawer');
    const list       = document.getElementById('cart-list');
    const countEl    = document.getElementById('cart-count');
    const totalEls   = document.querySelectorAll('[data-cart-total]');
    const sendBtn    = document.getElementById('send-order');
    const nameInput  = document.getElementById('customer-name');
    const notesInput = document.getElementById('customer-notes');

    const qtyOf = id => cart.get(id)?.qty ?? 0;

    function setQty(item, qty) {
        if (qty <= 0) cart.delete(item.id);
        else cart.set(item.id, { ...item, qty });
        render();
    }

    function render() {
        // Card steppers
        document.querySelectorAll('.menu-card').forEach(card => {
            const q = qtyOf(card.dataset.id);
            card.querySelector('[data-qty]').textContent = q;
            card.querySelector('[data-minus]').disabled = q === 0;
        });

        // Totals
        let units = 0, total = 0;
        cart.forEach(i => { units += i.qty; total += i.qty * i.price; });

        countEl.textContent = units;
        totalEls.forEach(el => el.textContent = money(total));
        bar.hidden = units === 0;
        sendBtn.disabled = units === 0;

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

    // Wire up menu cards
    document.querySelectorAll('.menu-card').forEach(card => {
        const item = {
            id: card.dataset.id,
            name: card.dataset.name,
            price: Number(card.dataset.price),
        };
        card.querySelector('[data-plus]').addEventListener('click', () => setQty(item, qtyOf(item.id) + 1));
        card.querySelector('[data-minus]').addEventListener('click', () => setQty(item, qtyOf(item.id) - 1));
    });

    // Drawer open/close
    const openDrawer  = () => { drawer.hidden = false; document.body.style.overflow = 'hidden'; };
    const closeDrawer = () => { drawer.hidden = true;  document.body.style.overflow = ''; };
    document.getElementById('open-cart').addEventListener('click', openDrawer);
    drawer.querySelectorAll('[data-close]').forEach(el => el.addEventListener('click', closeDrawer));
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && !drawer.hidden) closeDrawer(); });

    // Build WhatsApp message and open it
    sendBtn.addEventListener('click', () => {
        if (cart.size === 0) return;

        let total = 0;
        const lines = [];
        cart.forEach(i => {
            total += i.qty * i.price;
            lines.push(`• ${i.qty} x ${i.name} (${money(i.qty * i.price)})`);
        });

        let msg = `Hola ${cfg.name} ☕, quisiera hacer un pedido:\n\n${lines.join('\n')}\n\n*Total: ${money(total)}*`;

        const name = nameInput.value.trim();
        const notes = notesInput.value.trim();
        if (name)  msg += `\n\nNombre: ${name}`;
        if (notes) msg += `\nNotas: ${notes}`;

        window.open(`https://wa.me/${cfg.whatsapp}?text=${encodeURIComponent(msg)}`, '_blank', 'noopener');
    });

    render();
})();
</script>
@endpush
