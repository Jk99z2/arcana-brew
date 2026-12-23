<x-filament-panels::page>
    {{-- Camera scanner: the phone's own QR reader (BarcodeDetector) or jsQR (public/assets/js, loaded only when needed) --}}
    <script>
        window.arcanaScanner = function (wire) {
            return {
                on: false, msg: '', stream: null, detector: null, canvas: null,
                async start() {
                    this.msg = '';
                    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                        this.msg = 'Este navegador no deja usar la cámara aquí (necesita https). Busca por celular.';
                        return;
                    }
                    try {
                        this.stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
                    } catch (e) {
                        this.msg = 'No se pudo abrir la cámara. Revisa que el navegador tenga permiso.';
                        return;
                    }
                    const video = this.$refs.video;
                    video.srcObject = this.stream;
                    await video.play();
                    this.on = true;
                    if ('BarcodeDetector' in window) {
                        try { this.detector = new BarcodeDetector({ formats: ['qr_code'] }); } catch (e) { this.detector = null; }
                    }
                    if (!this.detector && !window.jsQR) {
                        await new Promise((resolve, reject) => {
                            const s = document.createElement('script');
                            s.src = @js(asset('assets/js/jsQR.js'));
                            s.onload = resolve; s.onerror = reject;
                            document.head.appendChild(s);
                        }).catch(() => { this.msg = 'No se pudo cargar el lector de QR.'; this.stop(); });
                    }
                    this.tick();
                },
                async tick() {
                    if (!this.on) return;
                    const video = this.$refs.video;
                    if (video.readyState >= 2) {
                        let value = null;
                        if (this.detector) {
                            try {
                                const codes = await this.detector.detect(video);
                                if (codes.length) value = codes[0].rawValue;
                            } catch (e) { this.detector = null; }
                        } else if (window.jsQR) {
                            this.canvas ??= document.createElement('canvas');
                            const w = video.videoWidth, h = video.videoHeight;
                            this.canvas.width = w; this.canvas.height = h;
                            const ctx = this.canvas.getContext('2d', { willReadFrequently: true });
                            ctx.drawImage(video, 0, 0, w, h);
                            const code = window.jsQR(ctx.getImageData(0, 0, w, h).data, w, h, { inversionAttempts: 'dontInvert' });
                            if (code) value = code.data;
                        }
                        if (value) {
                            this.stop();
                            if (navigator.vibrate) navigator.vibrate(80);
                            wire.scanned(value);
                            return;
                        }
                    }
                    setTimeout(() => this.tick(), 250);
                },
                stop() {
                    this.on = false;
                    if (this.stream) this.stream.getTracks().forEach(t => t.stop());
                    this.stream = null;
                },
            };
        };
    </script>

    <x-filament::section>
        <x-slot name="heading">Buscar cliente</x-slot>
        <x-slot name="description">Escanea el código de su tarjeta o escribe su nombre o celular.</x-slot>

        <div class="arcana-loyalty-search">
            <div x-data="arcanaScanner($wire)" wire:ignore class="arcana-scanner">
                <x-filament::button icon="heroicon-o-qr-code" x-show="!on" x-on:click="start()">Escanear QR</x-filament::button>
                <x-filament::button color="gray" x-show="on" x-cloak x-on:click="stop()">Cerrar cámara</x-filament::button>
                <video x-ref="video" x-show="on" x-cloak playsinline muted class="arcana-scanner__video"></video>
                <p x-show="msg" x-text="msg" x-cloak class="arcana-loyalty-error"></p>
            </div>

            <form wire:submit="search" class="arcana-loyalty-phone">
                <x-filament::input.wrapper>
                    <x-filament::input type="search" wire:model="term" placeholder="Nombre o celular (o sus últimos 4 números)" aria-label="Nombre o celular" />
                </x-filament::input.wrapper>
                <x-filament::button type="submit" color="gray" icon="heroicon-o-magnifying-glass">Buscar</x-filament::button>
            </form>
        </div>

        @if ($searchError)
            <p class="arcana-loyalty-error">{{ $searchError }}</p>
        @endif

        @if ($matches)
            <ul class="arcana-loyalty-matches">
                @foreach ($matches as $id => $label)
                    <li><x-filament::link tag="button" wire:click="select({{ $id }})">{{ $label }}</x-filament::link></li>
                @endforeach
            </ul>
        @endif
    </x-filament::section>

    @if (! $customer)
        <x-filament::section>
            <x-slot name="heading">Clientes con tarjeta ({{ $cardholderCount }})</x-slot>
            <x-slot name="description">Los que se registraron en /tarjeta, del más reciente al más antiguo. Toca uno para abrirlo.</x-slot>
            <x-slot name="afterHeader">
                <x-filament::button tag="a" :href="$listUrl" color="gray" size="sm">Ver en Clientes</x-filament::button>
            </x-slot>
            @forelse ($cardholders as $c)
                <div class="arcana-loyalty-row">
                    <span>
                        <x-filament::link tag="button" wire:click="select({{ $c->id }})">{{ $c->label() }}</x-filament::link>
                        <span class="arcana-loyalty-hint">{{ $c->phoneLabel() }} · desde el {{ $c->registered_at->locale('es')->isoFormat('D MMM YYYY') }}</span>
                    </span>
                    <span>{{ $c->loyaltyLabel() }}</span>
                </div>
            @empty
                <p class="arcana-loyalty-hint">Todavía nadie ha creado su tarjeta. Imprime el código con «QR para clientes».</p>
            @endforelse
            @if ($cardholderCount > count($cardholders))
                <p class="arcana-loyalty-hint">Se muestran los {{ count($cardholders) }} más recientes; todos están en Clientes › Con tarjeta.</p>
            @endif
        </x-filament::section>
    @endif

    @if ($customer)
        <x-filament::section>
            <x-slot name="heading">{{ $customer->label() }}</x-slot>
            <x-slot name="description">
                {{ $customer->phoneLabel() ?: 'Sin celular' }}
                · Cumpleaños: {{ $customer->birthdayLabel() ?? 'sin fecha' }}
                · {{ $customer->hasCard() ? 'Tiene tarjeta desde el '.$customer->registered_at->locale('es')->isoFormat('D [de] MMMM [de] YYYY') : 'Sin tarjeta (no se ha registrado en /tarjeta)' }}
            </x-slot>
            <x-slot name="afterHeader">
                <x-filament::button tag="a" :href="$saleUrl" icon="heroicon-o-shopping-cart">Registrar venta</x-filament::button>
                <x-filament::button tag="a" :href="$editUrl" color="gray">Editar cliente</x-filament::button>
                {{ $this->resetPinAction }}
                <x-filament::button color="gray" wire:click="clear">Otro cliente</x-filament::button>
            </x-slot>

            <div class="arcana-loyalty-progress">
                <strong>{{ $progress['on_card'] }} de {{ $progress['needed'] }} sellos</strong>
                <ol aria-hidden="true">
                    @for ($i = 1; $i <= $progress['needed']; $i++)
                        <li @class(['is-on' => $i <= $progress['on_card']])></li>
                    @endfor
                </ol>
                <span>{{ $progress['stamps'] }} {{ $progress['stamps'] === 1 ? 'sello' : 'sellos' }} en total · {{ $progress['cards'] }} {{ $progress['cards'] === 1 ? 'café gratis ganado' : 'cafés gratis ganados' }}
                    @if ($progress['owed'] > 0) · debe recuperar {{ $progress['owed'] }} de una tarjeta ya usada @endif
                </span>
            </div>
            <p class="arcana-loyalty-hint">El sello se agrega solo cuando su pedido queda como Entregado.</p>

            <div class="arcana-loyalty-actions">
                @if ($unstamped > 0)
                    {{ $this->pastOrdersAction }}
                @endif
                {{ $this->manualStampsAction }}
            </div>
            @if ($unstamped > 0)
                <p class="arcana-loyalty-hint">Tiene {{ $unstamped === 1 ? '1 pedido entregado' : $unstamped.' pedidos entregados' }} sin sello, de antes de la tarjeta.</p>
            @endif
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Cupones disponibles</x-slot>
            @forelse ($available as $reward)
                <div class="arcana-loyalty-row">
                    <span><strong>{{ $reward->label() }}</strong> · {{ $reward->expiryLabel() }}</span>
                    {{ ($this->redeemAction)(['reward' => $reward->id]) }}
                </div>
            @empty
                <p class="arcana-loyalty-hint">No tiene cupones disponibles.</p>
            @endforelse

            @if ($used->isNotEmpty())
                <h3 class="arcana-loyalty-subhead">Canjeados</h3>
                @foreach ($used as $reward)
                    <div class="arcana-loyalty-row">
                        <span>
                            {{ $reward->label() }} · {{ $reward->redeemed_at->locale('es')->isoFormat('D MMM, H:mm') }}
                            @if ($reward->orderItem) · {{ $reward->orderItem->order?->code }} {{ $reward->orderItem->summary() }} @endif
                            @if ($reward->redeemer) · {{ $reward->redeemer->name }} @endif
                        </span>
                        {{ ($this->undoRedemptionAction)(['reward' => $reward->id]) }}
                    </div>
                @endforeach
            @endif
        </x-filament::section>

        <x-filament::section collapsible>
            <x-slot name="heading">Sellos recientes</x-slot>
            @forelse ($stamps as $stamp)
                <div @class(['arcana-loyalty-row', 'is-void' => $stamp->voided_at])>
                    <span>
                        @if ($stamp->isManual())
                            {{ ($stamp->purchased_on ?? $stamp->created_at)->locale('es')->isoFormat('D MMM YYYY') }} · Compra a mano{{ $stamp->note ? ': '.$stamp->note : '' }}
                        @else
                            {{ ($stamp->purchased_on ?? $stamp->created_at)->locale('es')->isoFormat('D MMM YYYY') }} · {{ $stamp->order?->code }}
                        @endif
                        @if ($stamp->creator) · {{ $stamp->creator->name }} @endif
                        @if ($stamp->voided_at)
                            · deshecho {{ $stamp->voided_at->locale('es')->isoFormat('D MMM, H:mm') }}{{ $stamp->voider ? ' por '.$stamp->voider->name : '' }}: {{ $stamp->void_reason }}
                        @endif
                    </span>
                    @unless ($stamp->voided_at)
                        {{ ($this->undoStampAction)(['stamp' => $stamp->id]) }}
                    @endunless
                </div>
            @empty
                <p class="arcana-loyalty-hint">Todavía no tiene sellos.</p>
            @endforelse
        </x-filament::section>

        @if ($log->isNotEmpty())
            <x-filament::section collapsible collapsed>
                <x-slot name="heading">Bitácora</x-slot>
                @foreach ($log as $entry)
                    <div class="arcana-loyalty-row">
                        <span>{{ $entry->created_at->locale('es')->isoFormat('D MMM YYYY, H:mm') }} · {{ \App\Filament\Pages\Lealtad::logLabel($entry) }}</span>
                        <span>{{ $entry->user?->name ?? ($entry->action === 'card_linked' ? 'El cliente' : 'Automático') }}</span>
                    </div>
                @endforeach
            </x-filament::section>
        @endif
    @endif

    <style>
        [x-cloak] { display: none !important; }
        .arcana-loyalty-search { display: grid; gap: 1rem; }
        .arcana-scanner { display: grid; gap: .75rem; justify-items: start; }
        .arcana-scanner__video { width: min(420px, 100%); border-radius: .75rem; background: #000; }
        .arcana-loyalty-phone { display: flex; gap: .5rem; align-items: center; max-width: 28rem; }
        .arcana-loyalty-phone > :first-child { flex: 1; }
        .arcana-loyalty-error { color: rgb(220 38 38); font-weight: 600; margin-top: .75rem; }
        .arcana-loyalty-matches { margin-top: .75rem; display: grid; gap: .4rem; }
        .arcana-loyalty-progress { display: grid; gap: .6rem; }
        .arcana-loyalty-progress strong { font-size: 1.25rem; }
        .arcana-loyalty-progress ol { display: flex; gap: .4rem; flex-wrap: wrap; }
        .arcana-loyalty-progress li { width: 1.6rem; height: 1.6rem; border-radius: 9999px; border: 2px dashed rgb(156 163 175); }
        .arcana-loyalty-progress li.is-on { background: #264429; border: 2px solid #264429; }
        .arcana-loyalty-progress span, .arcana-loyalty-hint { color: rgb(107 114 128); font-size: .875rem; }
        .arcana-loyalty-hint { margin-top: .5rem; }
        .arcana-loyalty-actions { display: flex; flex-wrap: wrap; gap: .5rem; margin-top: 1rem; }
        .arcana-loyalty-row { display: flex; justify-content: space-between; align-items: center; gap: 1rem; padding: .5rem 0; border-bottom: 1px solid rgb(229 231 235); font-size: .9rem; }
        .arcana-loyalty-row:last-child { border-bottom: 0; }
        .arcana-loyalty-row.is-void { color: rgb(156 163 175); text-decoration: line-through; }
        .arcana-loyalty-subhead { font-weight: 600; margin: 1rem 0 .25rem; }
    </style>
</x-filament-panels::page>
