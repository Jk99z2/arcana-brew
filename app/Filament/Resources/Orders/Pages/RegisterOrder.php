<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Customers\CustomerFields;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Payments\PaymentFields;
use App\Models\Customer;
use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Models\Order;
use App\Models\Payment;
use App\Support\Ledger;
use App\Support\OrderBook;
use App\Support\OrderTotals;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The caja: tap a presentación to add it, + and − for quantity, price editable per line
 * (a thermo is recorded as the bottle or cup item at the thermo price), then the customer.
 * Shared by Nuevo pedido and Editar pedido.
 */
abstract class RegisterOrder extends Page
{
    protected static string $resource = OrderResource::class;

    protected string $view = 'filament.orders.register';

    /** Cart lines: key, item_id (saved line) or variant_id (new), name, presentation, list_price, qty, unit_price */
    public array $lines = [];

    /** Also show presentaciones and products that are switched off on the page */
    public bool $showAll = false;

    public ?array $data = [];

    /** «Pegar de WhatsApp» (Nuevo pedido only): what to check before saving, and the message's code */
    public array $pasteWarnings = [];

    public ?string $pastedCode = null;

    abstract protected function existingOrder(): ?Order;

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Grid::make(['default' => 1, 'md' => 2])->schema([
                    Select::make('customer_id')
                        ->label('Cliente')
                        ->placeholder('Sin cliente (venta de mostrador)')
                        ->options(fn () => $this->customerOptions())
                        ->searchable()
                        ->live()
                        ->createOptionForm(CustomerFields::make())
                        ->createOptionUsing(fn (array $data) => Customer::create($data)->getKey())
                        ->createOptionModalHeading('Nuevo cliente')
                        ->helperText(fn (Get $get) => $this->customerHint($get('customer_id'))),
                    TextInput::make('customer_name')
                        ->label('Nombre')
                        ->helperText('Opcional, para quien no está en Clientes.')
                        ->maxLength(120)
                        ->hidden(fn (Get $get) => filled($get('customer_id'))),
                    Select::make('source')
                        ->label('Cómo llegó')
                        ->options(Order::SOURCES)
                        ->default('panel')
                        ->selectablePlaceholder(false)
                        ->required(),
                ]),
                Textarea::make('notes')
                    ->label('Notas')
                    ->placeholder('Ej. sin azúcar, entregar a las 11')
                    ->rows(2)
                    ->maxLength(2000),
                // Used by «Entregado y pagado» only
                Fieldset::make('Si ya pagó')
                    ->columns(['default' => 1, 'md' => 2])
                    ->hidden(fn () => $this->existingOrder() !== null)
                    ->schema([
                        PaymentFields::method('payment_method'),
                        PaymentFields::reference('payment_reference', 'payment_method'),
                    ]),
            ]);
    }

    /** Under the customer: their balance, and a warning when this order passes their limit */
    protected function customerHint(mixed $customerId): ?string
    {
        $customer = filled($customerId) ? Customer::find($customerId) : null;
        if (! $customer) {
            return null;
        }

        // An order being edited already counts in what they owe
        $extra = $this->existingOrder()
            ? OrderTotals::cents($this->cartTotal()) - OrderTotals::cents($this->existingOrder()->total)
            : OrderTotals::cents($this->cartTotal());

        return collect([
            $customer->owes() || OrderTotals::cents($customer->balance) < 0 ? $customer->balanceLabel().'.' : null,
            Ledger::limitWarning($customer, OrderTotals::money(max(0, $extra))) ? 'Con este pedido pasa su límite de fiado ('.OrderTotals::format($customer->credit_limit).').' : null,
        ])->filter()->implode(' ') ?: null;
    }

    protected function customerOptions(): array
    {
        $current = $this->data['customer_id'] ?? null;

        return Customer::query()
            ->where(fn ($q) => $q->where('active', true)->when($current, fn ($q) => $q->orWhere('id', $current)))
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Customer $c) => [$c->id => $c->label()])
            ->all();
    }

    /** Products with their presentaciones, as buttons */
    protected function getViewData(): array
    {
        $products = MenuItem::with('variants')->orderBy('sort')->orderBy('id')->get()
            ->filter(fn (MenuItem $item) => $this->showAll || $item->available)
            ->map(fn (MenuItem $item) => [
                'name' => $item->name,
                'available' => $item->available,
                'variants' => $item->variants
                    ->filter(fn (MenuItemVariant $v) => $this->showAll || $v->available)
                    ->map(fn (MenuItemVariant $v) => [
                        'id' => $v->id,
                        'label' => $v->presentationLabel(),
                        'price' => OrderTotals::format($v->price),
                        'available' => $item->available && $v->available,
                    ])
                    ->values()->all(),
            ])
            ->filter(fn (array $p) => $p['variants'] !== [])
            ->values()->all();

        return [
            'products' => $products,
            'total' => OrderTotals::format($this->cartTotal()),
            'count' => array_sum(array_map(fn ($l) => (int) $l['qty'], $this->lines)),
            'isEdit' => $this->existingOrder() !== null,
            'pasteWarnings' => $this->pasteWarnings,
            'pastedCode' => $this->pastedCode,
        ];
    }

    public function cartTotal(): string
    {
        return OrderTotals::total(array_map(fn ($l) => [
            'qty' => (int) $l['qty'],
            'unit_price' => is_numeric($l['unit_price']) ? $l['unit_price'] : 0,
        ], $this->lines));
    }

    public function lineTotal(array $line): string
    {
        return OrderTotals::format(OrderTotals::line((int) $line['qty'], is_numeric($line['unit_price']) ? $line['unit_price'] : 0));
    }

    public function addVariant(int $variantId): void
    {
        // Same presentación again (new line at the menu price): one more of it
        foreach ($this->lines as $key => $line) {
            if (($line['variant_id'] ?? null) === $variantId && ! isset($line['item_id'])
                && OrderTotals::same($line['unit_price'], $line['list_price'])) {
                $this->lines[$key]['qty'] = min(OrderBook::MAX_QTY, (int) $line['qty'] + 1);

                return;
            }
        }

        $variant = MenuItemVariant::with('menuItem')->find($variantId);
        if (! $variant) {
            return;
        }

        $key = (string) Str::ulid();
        $this->lines[$key] = [
            'variant_id' => $variant->id,
            'name' => $variant->menuItem?->name ?? 'Producto',
            'presentation' => $variant->presentationLabel(),
            'list_price' => OrderTotals::money(OrderTotals::cents($variant->price)),
            'qty' => 1,
            'unit_price' => OrderTotals::money(OrderTotals::cents($variant->price)),
        ];
    }

    public function increment(string $key): void
    {
        if (isset($this->lines[$key])) {
            $this->lines[$key]['qty'] = min(OrderBook::MAX_QTY, (int) $this->lines[$key]['qty'] + 1);
        }
    }

    public function decrement(string $key): void
    {
        if (! isset($this->lines[$key])) {
            return;
        }
        $qty = (int) $this->lines[$key]['qty'] - 1;
        if ($qty < 1) {
            unset($this->lines[$key]);

            return;
        }
        $this->lines[$key]['qty'] = $qty;
    }

    public function removeLine(string $key): void
    {
        unset($this->lines[$key]);
    }

    public function resetPrice(string $key): void
    {
        if (isset($this->lines[$key]) && $this->lines[$key]['list_price'] !== null) {
            $this->lines[$key]['unit_price'] = $this->lines[$key]['list_price'];
        }
    }

    public function save(bool $delivered = false, bool $paid = false): void
    {
        $data = $this->form->getState();
        if (! $this->existingOrder() && filled($this->pastedCode)) {
            $data['code'] = $this->pastedCode;
        }
        if ($paid && ! array_key_exists($data['payment_method'] ?? '', Payment::METHODS)) {
            $data['payment_method'] = 'efectivo';
        }

        $order = DB::transaction(function () use ($data, $delivered, $paid) {
            $order = OrderBook::save($data, $this->linesForSaving(), $this->existingOrder(), $delivered || $paid);
            if ($paid) {
                Ledger::payRemaining($order, $data['payment_method'], $data['payment_reference'] ?? null);
            }

            return $order->fresh('items');
        });

        $this->afterSave($order, $delivered || $paid, $paid);

        if ($order->customer && ($warning = Ledger::limitWarning($order->customer->fresh()))) {
            Notification::make()->warning()->title('Límite de fiado')->body($warning)->persistent()->send();
        }
    }

    public function saveDelivered(): void
    {
        $this->save(true);
    }

    /** «Entregado y pagado»: delivered and charged in full with the method chosen in «Si ya pagó» */
    public function savePaid(): void
    {
        $this->save(true, true);
    }

    abstract protected function afterSave(Order $order, bool $delivered, bool $paid = false): void;

    /** Error keys from OrderBook use positions ("lines.0.qty"); the screen uses line keys */
    protected function linesForSaving(): array
    {
        $out = [];
        foreach (array_values($this->lines) as $line) {
            $out[] = array_intersect_key($line, array_flip(['item_id', 'variant_id', 'qty', 'unit_price']));
        }

        return $out;
    }

    protected function viewOrderAction(Order $order): Action
    {
        return Action::make('view')->label('Ver pedido')->url(OrderResource::getUrl('view', ['record' => $order]));
    }

    protected function notifySaved(Order $order, string $title): void
    {
        Notification::make()
            ->success()
            ->title($title)
            ->body($order->customerLabel().' · '.OrderTotals::format($order->total))
            ->actions([$this->viewOrderAction($order)])
            ->send();
    }
}
