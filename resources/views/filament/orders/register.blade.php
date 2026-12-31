<x-filament-panels::page>
    <div class="arcana-caja">
        {{-- Products: tap a presentación to add it --}}
        <x-filament::section class="arcana-caja__menu">
            <x-slot name="heading">Menú</x-slot>
            <x-slot name="afterHeader">
                <label class="arcana-caja__toggle">
                    <input type="checkbox" wire:model.live="showAll">
                    Mostrar apagados
                </label>
            </x-slot>

            @forelse ($products as $product)
                <div class="arcana-caja__product" wire:key="product-{{ $loop->index }}">
                    <div class="arcana-caja__name">{{ $product['name'] }}</div>
                    <div class="arcana-caja__buttons">
                        @foreach ($product['variants'] as $variant)
                            <button type="button"
                                    class="arcana-caja__add @if (! $variant['available']) is-off @endif"
                                    wire:click="addVariant({{ $variant['id'] }})"
                                    wire:key="variant-{{ $variant['id'] }}"
                                    title="Agregar {{ $product['name'] }} · {{ $variant['label'] }}">
                                <span>{{ $variant['label'] }}</span>
                                <strong>{{ $variant['price'] }}</strong>
                            </button>
                        @endforeach
                    </div>
                </div>
            @empty
                <p class="arcana-caja__muted">No hay productos disponibles. Actívalos en Menú o marca «Mostrar apagados».</p>
            @endforelse
        </x-filament::section>

        {{-- Cart and customer --}}
        <div class="arcana-caja__side">
            <x-filament::section>
                <x-slot name="heading">
                    {{ $isEdit ? 'Pedido' : 'Nuevo pedido' }}
                    @if ($count > 0)
                        · {{ $count }} {{ $count === 1 ? 'producto' : 'productos' }}
                    @endif
                </x-slot>

                @if ($pastedCode || $pasteWarnings)
                    <div class="arcana-caja__paste" role="status">
                        <div class="arcana-caja__paste-head">
                            <strong>Desde WhatsApp{{ $pastedCode ? ' · '.$pastedCode : '' }}</strong>
                            @if ($pasteWarnings)
                                <button type="button" wire:click="$set('pasteWarnings', [])">Ocultar avisos</button>
                            @endif
                        </div>
                        @if ($pasteWarnings)
                            <ul>
                                @foreach ($pasteWarnings as $warning)
                                    <li>{{ $warning }}</li>
                                @endforeach
                            </ul>
                        @else
                            <p class="arcana-caja__muted">Revisa el pedido y guárdalo.</p>
                        @endif
                    </div>
                @endif

                @error('lines') <p class="arcana-caja__error">{{ $message }}</p> @enderror

                @forelse ($lines as $key => $line)
                    <div class="arcana-caja__line" wire:key="line-{{ $key }}">
                        <div class="arcana-caja__line-top">
                            <div>
                                <div class="arcana-caja__line-name">{{ $line['name'] }}</div>
                                <div class="arcana-caja__muted">{{ $line['presentation'] }}</div>
                            </div>
                            <button type="button" class="arcana-caja__remove" wire:click="removeLine('{{ $key }}')" title="Quitar">×</button>
                        </div>
                        <div class="arcana-caja__line-bottom">
                            <div class="arcana-caja__qty">
                                <button type="button" wire:click="decrement('{{ $key }}')" aria-label="Uno menos">−</button>
                                <span>{{ $line['qty'] }}</span>
                                <button type="button" wire:click="increment('{{ $key }}')" aria-label="Uno más">+</button>
                            </div>
                            <label class="arcana-caja__price">
                                <span>$</span>
                                <input type="number" inputmode="decimal" min="0" step="0.5"
                                       wire:model.blur="lines.{{ $key }}.unit_price"
                                       aria-label="Precio de {{ $line['name'] }}">
                                <span class="arcana-caja__muted">c/u</span>
                            </label>
                            <strong class="arcana-caja__line-total">{{ $this->lineTotal($line) }}</strong>
                        </div>
                        @if ($line['list_price'] !== null && is_numeric($line['unit_price']) && ! \App\Support\OrderTotals::same($line['unit_price'], $line['list_price']))
                            <div class="arcana-caja__edited">
                                Precio cambiado a mano (menú: {{ \App\Support\OrderTotals::format($line['list_price']) }}), sin promociones.
                                <button type="button" wire:click="resetPrice('{{ $key }}')">Usar precio del menú</button>
                            </div>
                        @endif
                        @if ($lineDiscounts[$key] ?? null)
                            <div class="arcana-caja__line-promo">Con promoción: −{{ $lineDiscounts[$key] }}</div>
                        @endif
                        @foreach (['qty', 'unit_price'] as $field)
                            @error("lines.{$loop->parent->index}.{$field}") <p class="arcana-caja__error">{{ $message }}</p> @enderror
                        @endforeach
                        @error("lines.{$loop->index}") <p class="arcana-caja__error">{{ $message }}</p> @enderror
                    </div>
                @empty
                    <p class="arcana-caja__muted">Toca un producto del menú para agregarlo.</p>
                @endforelse

                <div class="arcana-caja__coupon">
                    <label class="arcana-caja__coupon-field">
                        <span>Cupón</span>
                        <input type="text" wire:model.blur="coupon" placeholder="Código" maxlength="30" autocapitalize="characters" aria-label="Código de cupón" @disabled($promosOff)>
                    </label>
                    <label class="arcana-caja__toggle">
                        <input type="checkbox" wire:model.live="promosOff">
                        Sin promociones
                    </label>
                </div>
                @if ($couponError)
                    <p class="arcana-caja__error">{{ $couponError }}</p>
                @else
                    @error('coupon') <p class="arcana-caja__error">{{ $message }}</p> @enderror
                @endif
                @if ($promosToday)
                    <p class="arcana-caja__muted arcana-caja__hint">Hoy aplica{{ count($promosToday) > 1 ? 'n' : '' }}: {{ implode(', ', $promosToday) }}.</p>
                @endif

                @if ($discounts)
                    <div class="arcana-caja__sub">
                        <span>Subtotal</span>
                        <span>{{ $subtotal }}</span>
                    </div>
                    @foreach ($discounts as $discount)
                        <div class="arcana-caja__sub arcana-caja__sub--promo">
                            <span>{{ $discount['name'] }}</span>
                            <span>−{{ $discount['amount'] }}</span>
                        </div>
                    @endforeach
                @endif
                <div class="arcana-caja__total">
                    <span>Total</span>
                    <strong>{{ $total }}</strong>
                </div>
                <p class="arcana-caja__muted arcana-caja__hint">
                    ¿Venta en termo? Agrega la bebida en botella (o en vaso si no hay botella) y cambia el precio.
                </p>
            </x-filament::section>

            <x-filament::section>
                {{ $this->form }}

                @if ($editNote)
                    <p class="arcana-caja__muted arcana-caja__hint" role="status">{{ $editNote }}</p>
                @endif

                <div class="arcana-caja__actions">
                    @if ($isEdit)
                        <x-filament::button wire:click="save" wire:loading.attr="disabled" wire:target="save">
                            Guardar cambios
                        </x-filament::button>
                    @else
                        <x-filament::button wire:click="savePaid" color="success" icon="heroicon-o-banknotes" wire:loading.attr="disabled" wire:target="save,saveDelivered,savePaid">
                            Entregado y pagado
                        </x-filament::button>
                        <x-filament::button wire:click="saveDelivered" color="gray" wire:loading.attr="disabled" wire:target="save,saveDelivered,savePaid">
                            Entregado, paga después
                        </x-filament::button>
                        <x-filament::button wire:click="save" color="gray" wire:loading.attr="disabled" wire:target="save,saveDelivered,savePaid">
                            Por entregar
                        </x-filament::button>
                    @endif
                </div>
            </x-filament::section>
        </div>
    </div>

    <style>
        .arcana-caja { display: grid; gap: 1.5rem; grid-template-columns: 1fr; align-items: start; }
        @media (min-width: 1024px) { .arcana-caja { grid-template-columns: minmax(0, 3fr) minmax(0, 2fr); } .arcana-caja__side { position: sticky; top: 5rem; } }
        .arcana-caja__side { display: grid; gap: 1.5rem; }
        .arcana-caja__toggle { display: inline-flex; gap: .4rem; align-items: center; font-size: .875rem; color: rgb(107 114 128); cursor: pointer; }
        .arcana-caja__product + .arcana-caja__product { margin-top: 1rem; }
        .arcana-caja__name { font-weight: 600; margin-bottom: .4rem; }
        .arcana-caja__buttons { display: flex; flex-wrap: wrap; gap: .5rem; }
        .arcana-caja__add { display: inline-flex; flex-direction: column; align-items: flex-start; gap: .1rem; min-width: 8.5rem; padding: .6rem .8rem; border-radius: .6rem; border: 1px solid #B2D1B8; background: #EEF5EF; color: #1A301D; text-align: left; cursor: pointer; font-size: .875rem; line-height: 1.2; }
        .arcana-caja__add:hover { background: #D7E8DA; }
        .arcana-caja__add:active { transform: scale(.98); }
        .arcana-caja__add strong { font-size: 1rem; }
        .arcana-caja__add.is-off { background: transparent; border-style: dashed; color: rgb(107 114 128); }
        .arcana-caja__muted { color: rgb(107 114 128); font-size: .875rem; }
        .arcana-caja__line { padding: .75rem 0; border-bottom: 1px solid rgb(229 231 235); }
        .arcana-caja__line-top, .arcana-caja__line-bottom { display: flex; justify-content: space-between; align-items: center; gap: .75rem; }
        .arcana-caja__line-bottom { margin-top: .5rem; }
        .arcana-caja__line-name { font-weight: 600; }
        .arcana-caja__remove { font-size: 1.25rem; line-height: 1; padding: .1rem .45rem; border-radius: .4rem; color: rgb(107 114 128); cursor: pointer; }
        .arcana-caja__remove:hover { background: rgb(243 244 246); color: #b91c1c; }
        .arcana-caja__qty { display: inline-flex; align-items: center; gap: .5rem; }
        .arcana-caja__qty button { width: 2.25rem; height: 2.25rem; border-radius: 999px; border: 1px solid rgb(209 213 219); font-size: 1.15rem; cursor: pointer; }
        .arcana-caja__qty button:hover { background: rgb(243 244 246); }
        .arcana-caja__qty span { min-width: 1.5rem; text-align: center; font-weight: 600; }
        .arcana-caja__price { display: inline-flex; align-items: center; gap: .25rem; }
        .arcana-caja__price input { width: 5rem; padding: .35rem .5rem; border-radius: .4rem; border: 1px solid rgb(209 213 219); background: transparent; text-align: right; }
        .arcana-caja__line-total { min-width: 4rem; text-align: right; }
        .arcana-caja__edited { margin-top: .4rem; font-size: .8rem; color: #92400e; }
        .arcana-caja__edited button { text-decoration: underline; cursor: pointer; }
        .arcana-caja__total { display: flex; justify-content: space-between; align-items: baseline; padding-top: .9rem; font-size: 1.25rem; }
        .arcana-caja__hint { margin-top: .5rem; }
        .arcana-caja__line-promo { margin-top: .35rem; font-size: .8rem; color: #166534; }
        .arcana-caja__coupon { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: .75rem; padding-top: .9rem; }
        .arcana-caja__coupon-field { display: inline-flex; align-items: center; gap: .5rem; font-size: .875rem; }
        .arcana-caja__coupon-field input { width: 9rem; padding: .35rem .5rem; border-radius: .4rem; border: 1px solid rgb(209 213 219); background: transparent; text-transform: uppercase; }
        .arcana-caja__coupon-field input:disabled { opacity: .5; }
        .arcana-caja__sub { display: flex; justify-content: space-between; gap: .75rem; padding-top: .5rem; font-size: .9rem; }
        .arcana-caja__sub--promo { color: #166534; }
        .arcana-caja__error { color: #b91c1c; font-size: .875rem; margin: .35rem 0; }
        .arcana-caja__actions { display: flex; flex-wrap: wrap; gap: .75rem; margin-top: 1.25rem; }
        .arcana-caja__paste { margin-bottom: .75rem; padding: .7rem .85rem; border-radius: .6rem; border: 1px solid #fcd34d; background: #fffbeb; color: #78350f; font-size: .875rem; }
        .arcana-caja__paste-head { display: flex; justify-content: space-between; gap: .75rem; align-items: baseline; }
        .arcana-caja__paste-head button { text-decoration: underline; cursor: pointer; font-size: .8rem; }
        .arcana-caja__paste ul { margin: .4rem 0 0; padding-left: 1.1rem; list-style: disc; }
        .arcana-caja__paste li + li { margin-top: .25rem; }
        .dark .arcana-caja__paste { background: rgba(251, 191, 36, .1); border-color: rgba(251, 191, 36, .4); color: #fde68a; }
        .dark .arcana-caja__add { background: rgba(62, 116, 74, .25); border-color: #3E744A; color: #EEF5EF; }
        .dark .arcana-caja__add:hover { background: rgba(62, 116, 74, .4); }
        .dark .arcana-caja__line { border-color: rgb(55 65 81); }
        .dark .arcana-caja__qty button, .dark .arcana-caja__price input { border-color: rgb(75 85 99); }
        .dark .arcana-caja__edited { color: #fbbf24; }
        .dark .arcana-caja__line-promo, .dark .arcana-caja__sub--promo { color: #86efac; }
        .dark .arcana-caja__coupon-field input { border-color: rgb(75 85 99); }
    </style>
</x-filament-panels::page>
