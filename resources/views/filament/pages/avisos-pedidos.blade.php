{{-- Avisos de pedidos (App\Filament\Pages\AvisosPedidos): live list of online orders --}}
<x-filament-panels::page>
    @php($unseen = $this->unseenCount())
    <div class="arcana-alerts-bar">
        <span class="arcana-alerts-bar__count" data-arcana-unseen="{{ $unseen }}" aria-live="polite">
            @if ($unseen === 0)
                Todo visto.
            @elseif ($unseen === 1)
                1 pedido nuevo sin ver.
            @else
                {{ $unseen }} pedidos nuevos sin ver.
            @endif
        </span>
        {{-- Its state lives in this phone (localStorage), so the page's updates leave it alone --}}
        <span wire:ignore>
            <button type="button" class="arcana-alerts-bar__sound" data-arcana-sound aria-pressed="false" title="Suena y vibra en este teléfono cuando llega un pedido, mientras esta página está abierta">
                Sonido apagado
            </button>
        </span>
    </div>

    {{ $this->table }}

    <style>
        .arcana-alerts-bar { display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; justify-content: space-between; }
        .arcana-alerts-bar__count { font-weight: 600; }
        .arcana-alerts-bar__sound { border: 1px solid rgb(209 213 219); border-radius: 999px; padding: .3rem .8rem; font-size: .85rem; font-weight: 600; background: transparent; cursor: pointer; }
        .arcana-alerts-bar__sound[aria-pressed="true"] { background: #264429; border-color: #264429; color: #fff; }
        /* A new order nobody has seen yet */
        .fi-ta-row.arcana-unseen { background: #FFF7E0; box-shadow: inset 4px 0 0 #D97706; }
        .dark .fi-ta-row.arcana-unseen { background: rgb(120 53 15 / .25); }
    </style>

    <script>
    (() => {
        const counter = document.querySelector('[data-arcana-unseen]');
        const button = document.querySelector('[data-arcana-sound]');
        if (!counter || !button || button.dataset.ready) return;
        button.dataset.ready = '1';

        const KEY = 'arcana.avisos.sonido';
        const baseTitle = document.title.replace(/^\(\d+\)\s*/, '');
        let audio = null;
        let last = null;
        let on = false;
        try { on = localStorage.getItem(KEY) === '1'; } catch (e) { /* private mode */ }

        const show = () => {
            button.setAttribute('aria-pressed', String(on));
            button.textContent = on ? 'Sonido encendido' : 'Sonido apagado';
        };

        // Browsers only allow sound after a tap on the page: the context starts on the first one
        const unlock = () => {
            if (!on) return;
            try {
                audio ??= new (window.AudioContext || window.webkitAudioContext)();
                if (audio.state === 'suspended') audio.resume();
            } catch (e) { audio = null; }
        };
        document.addEventListener('pointerdown', unlock, { passive: true });

        // Two short tones and a vibration (Android)
        const ping = () => {
            if (!on) return;
            try { navigator.vibrate?.([200, 100, 200]); } catch (e) { /* no vibration */ }
            if (!audio || audio.state !== 'running') return;
            [0, 0.22].forEach((at, i) => {
                const osc = audio.createOscillator();
                const gain = audio.createGain();
                osc.frequency.value = i ? 1046 : 784;
                gain.gain.setValueAtTime(0.0001, audio.currentTime + at);
                gain.gain.exponentialRampToValueAtTime(0.3, audio.currentTime + at + 0.02);
                gain.gain.exponentialRampToValueAtTime(0.0001, audio.currentTime + at + 0.18);
                osc.connect(gain).connect(audio.destination);
                osc.start(audio.currentTime + at);
                osc.stop(audio.currentTime + at + 0.2);
            });
        };

        // The table asks for news every few seconds; the count above it changes with it
        const check = () => {
            const el = document.querySelector('[data-arcana-unseen]');
            if (!el) return;
            const count = Number(el.dataset.arcanaUnseen) || 0;
            if (last !== null && count > last) ping();
            last = count;
            document.title = (count > 0 ? `(${count}) ` : '') + baseTitle;
        };
        new MutationObserver(check).observe(document.querySelector('.fi-page') || document.body, { subtree: true, attributes: true, attributeFilter: ['data-arcana-unseen'], childList: true });
        check();

        button.addEventListener('click', () => {
            on = !on;
            try { localStorage.setItem(KEY, on ? '1' : '0'); } catch (e) { /* private mode */ }
            show();
            unlock();
            ping();
        });
        show();
    })();
    </script>
</x-filament-panels::page>
