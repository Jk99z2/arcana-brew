<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Customer;
use App\Models\LoyaltyLog;
use App\Models\MenuItemVariant;
use App\Models\Order;
use App\Models\Reward;
use App\Models\Stamp;
use App\Support\Loyalty;
use App\Support\OrderTotals;
use App\Support\QrImage;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Tarjeta de lealtad, staff side: find a customer by scanning their QR with the phone camera
 * or by name or phone (or pick them from the list of customers with a tarjeta), then record a sale (the caja, with the customer chosen), canjear a coupon,
 * or undo a sello or a canje (with a reason, kept in the bitácora). Purchases from before the
 * tarjeta: «Sellos de pedidos anteriores» (delivered orders without a sello) and «Agregar compras
 * a mano» (purchases that aren't orders in the app).
 */
class Lealtad extends Page
{
    /** Searches (phone or QR) per partner per minute */
    public const SEARCHES_PER_MINUTE = 30;

    /** Customers with a tarjeta listed on the page before choosing one (all of them are in Clientes › Con tarjeta) */
    public const CARDHOLDERS_SHOWN = 50;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQrCode;

    protected static ?string $navigationLabel = 'Lealtad';

    protected static ?string $title = 'Tarjeta de lealtad';

    protected static ?string $slug = 'lealtad';

    protected static ?int $navigationSort = -1;

    protected string $view = 'filament.pages.lealtad';

    #[Url(as: 'cliente')]
    public ?int $customerId = null;

    /** Name or phone typed in the search box */
    public string $term = '';

    /** Matches of a search: id => label */
    public array $matches = [];

    public ?string $searchError = null;

    /**
     * Search by phone (4 or more digits, no letters: full number or its last digits) or by name
     * (2 or more letters, any part of it).
     */
    public function search(): void
    {
        $this->matches = [];
        $this->searchError = null;
        if (! $this->allowSearch()) {
            return;
        }

        $term = trim($this->term);
        $digits = preg_replace('/\D+/', '', $term);
        $byPhone = ! preg_match('/\p{L}/u', $term);

        if ($byPhone) {
            if (strlen($digits) < 4) {
                $this->searchError = 'Escribe un nombre o al menos 4 números del celular.';

                return;
            }
            $digits = strlen($digits) > 10 ? (Customer::normalizePhone($digits) ?? $digits) : $digits;
            $query = Customer::where('phone', 'like', '%'.$digits.'%');
        } else {
            if (mb_strlen($term) < 2) {
                $this->searchError = 'Escribe al menos 2 letras del nombre.';

                return;
            }
            // % and _ are LIKE wildcards; names don't need them
            $query = Customer::where('name', 'like', '%'.str_replace(['%', '_'], '', $term).'%');
        }

        $found = $query->orderByDesc('active')->orderBy('name')->limit(10)->get();
        if ($found->count() === 1) {
            $this->select($found->first()->id);
        } elseif ($found->isEmpty()) {
            $this->searchError = $byPhone ? 'No hay clientes con ese celular.' : 'No hay clientes con ese nombre.';
        } else {
            $this->matches = $found->mapWithKeys(fn (Customer $c) => [
                $c->id => $c->label().($c->phone ? ' · '.$c->phoneLabel() : '').($c->hasCard() ? ' · con tarjeta' : ''),
            ])->all();
        }
    }

    /** Called by the camera scanner with what the QR holds */
    public function scanned(string $token): void
    {
        $this->matches = [];
        $this->searchError = null;
        if (! $this->allowSearch()) {
            return;
        }

        $token = trim($token);
        $customer = strlen($token) === 64 ? Customer::where('qr_token', $token)->first() : null;
        if (! $customer) {
            $this->searchError = 'Ese código no es de una tarjeta de cliente.';

            return;
        }
        $this->select($customer->id);
    }

    public function select(int $id): void
    {
        $this->customerId = Customer::whereKey($id)->exists() ? $id : null;
        $this->matches = [];
    }

    public function clear(): void
    {
        $this->customerId = null;
        $this->term = '';
        $this->matches = [];
        $this->searchError = null;
    }

    public function customer(): ?Customer
    {
        return $this->customerId ? Customer::find($this->customerId) : null;
    }

    protected function getViewData(): array
    {
        $customer = $this->customer();
        if (! $customer) {
            // Who has a tarjeta, newest first, with where their card is
            return [
                'customer' => null,
                'cardholders' => Customer::withCard()->withLoyalty()->orderByDesc('registered_at')->limit(self::CARDHOLDERS_SHOWN)->get(),
                'cardholderCount' => Customer::withCard()->count(),
                'listUrl' => CustomerResource::getUrl('index', ['activeTab' => 'con_tarjeta']),
            ];
        }

        return [
            'customer' => $customer,
            'progress' => Loyalty::progress($customer),
            'available' => $customer->rewards()->available()->orderByRaw('expires_at is null')->orderBy('expires_at')->get(),
            'used' => $customer->rewards()->whereNotNull('redeemed_at')->with('orderItem.order', 'redeemer')->latest('redeemed_at')->limit(5)->get(),
            'stamps' => $customer->stamps()->with('order', 'creator', 'voider')->latest('id')->limit(15)->get(),
            'unstamped' => Loyalty::unstampedOrders($customer)->count(),
            'log' => $customer->loyaltyLog()->with('user')->latest('id')->limit(10)->get(),
            'saleUrl' => OrderResource::getUrl('create', ['cliente' => $customer->id]),
            'editUrl' => CustomerResource::getUrl('edit', ['record' => $customer]),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('cardQr')
                ->label('QR para clientes')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->tooltip('Imagen del código que lleva a '.route('card').' para imprimir o compartir')
                ->action(fn () => self::cardPageQrDownload()),
        ];
    }

    /** PNG of the QR that opens /tarjeta (sign up or log in), built from APP_URL */
    public static function cardPageQrDownload(): StreamedResponse
    {
        $png = QrImage::png(route('card'), 20);

        return response()->streamDownload(fn () => print ($png), 'qr-tarjeta-arcana.png', ['Content-Type' => 'image/png']);
    }

    public function redeemAction(): Action
    {
        return Action::make('redeem')
            ->label('Canjear')
            ->icon(Heroicon::OutlinedGift)
            ->color('success')
            ->modalHeading(fn (array $arguments) => 'Canjear '.mb_strtolower(Reward::find($arguments['reward'] ?? 0)?->label() ?? 'cupón'))
            ->modalDescription(function () {
                $max = Loyalty::freeCoffeeMax();

                return 'Se registra un pedido entregado con la bebida gratis'
                    .($max ? ' (cubre hasta '.OrderTotals::format($max).'; lo demás se cobra)' : '')
                    .'. No suma sello.';
            })
            ->modalSubmitActionLabel('Canjear')
            ->schema([
                Select::make('variant_id')
                    ->label('Bebida')
                    ->options(fn () => self::drinkOptions())
                    ->searchable()
                    ->required(),
            ])
            ->action(function (array $data, array $arguments) {
                $reward = Reward::where('customer_id', $this->customerId)->find($arguments['reward'] ?? 0);
                if (! $reward) {
                    Notification::make()->danger()->title('Ese cupón ya no existe.')->send();

                    return;
                }
                $order = Loyalty::redeem($reward, (int) $data['variant_id'], auth()->id());
                Notification::make()->success()
                    ->title($reward->label().' canjeado')
                    ->body($order->code.' · '.$order->summary())
                    ->send();
            });
    }

    /** Delivered orders of this customer that have no sello (from before the tarjeta) */
    public function pastOrdersAction(): Action
    {
        return Action::make('pastOrders')
            ->label('Sellos de pedidos anteriores')
            ->icon(Heroicon::OutlinedClock)
            ->color('gray')
            ->modalHeading('Sellos de pedidos anteriores')
            ->modalDescription('Pedidos entregados de este cliente que no tienen sello (por ejemplo, de antes de la tarjeta). Cada uno da su sello, como si se entregara hoy; un pedido nunca da sello dos veces.')
            ->modalSubmitActionLabel('Dar sellos')
            ->schema(fn () => [
                CheckboxList::make('orders')
                    ->label('Pedidos')
                    ->options(fn () => ($c = $this->customer()) ? Loyalty::unstampedOrders($c)->mapWithKeys(fn (Order $o) => [
                        $o->id => $o->code.' · '.$o->delivered_at?->locale('es')->isoFormat('D MMM YYYY').' · '.$o->summary().' · '.OrderTotals::format($o->total),
                    ])->all() : [])
                    ->default(fn () => ($c = $this->customer()) ? Loyalty::unstampedOrders($c)->pluck('id')->all() : [])
                    ->bulkToggleable()
                    ->required(),
            ])
            ->action(function (array $data) {
                $customer = $this->customer();
                if (! $customer) {
                    return;
                }
                $added = Loyalty::stampPastOrders($customer, $data['orders'] ?? [], auth()->id());
                Notification::make()->success()
                    ->title($added === 1 ? '1 sello agregado' : "$added sellos agregados")
                    ->body(Loyalty::progress($customer)['on_card'].' de '.Loyalty::stampsNeeded().' en su tarjeta.')
                    ->send();
            });
    }

    /** Sellos for purchases that aren't orders in the app (before the app, a paper note…) */
    public function manualStampsAction(): Action
    {
        return Action::make('manualStamps')
            ->label('Agregar compras a mano')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('gray')
            ->modalHeading('Agregar compras a mano')
            ->modalDescription(fn () => 'Para compras que no están en Pedidos. '
                .(Loyalty::mode() === 'drink' ? 'Va 1 sello por bebida.' : 'Va 1 sello por compra.')
                .' Si el pedido sí está en Pedidos, usa «Sellos de pedidos anteriores».')
            ->modalSubmitActionLabel('Agregar sellos')
            ->schema([
                TextInput::make('count')
                    ->label(fn () => Loyalty::mode() === 'drink' ? 'Bebidas' : 'Compras')
                    ->helperText('Cuántos sellos agregar.')
                    ->integer()
                    ->minValue(1)
                    ->maxValue(Loyalty::MAX_MANUAL)
                    ->default(1)
                    ->required(),
                DatePicker::make('purchased_on')
                    ->label('Fecha de la compra')
                    ->default(now())
                    ->maxDate(now())
                    ->required(),
                TextInput::make('note')
                    ->label('Nota')
                    ->placeholder('Ej. compras de noviembre, de la libreta')
                    ->maxLength(200),
            ])
            ->action(function (array $data) {
                $customer = $this->customer();
                if (! $customer) {
                    return;
                }
                $added = Loyalty::addManualStamps($customer, $data['count'], $data['purchased_on'], $data['note'] ?? null, auth()->id());
                Notification::make()->success()
                    ->title($added === 1 ? '1 sello agregado' : "$added sellos agregados")
                    ->body(Loyalty::progress($customer)['on_card'].' de '.Loyalty::stampsNeeded().' en su tarjeta.')
                    ->send();
            });
    }

    public function undoStampAction(): Action
    {
        return Action::make('undoStamp')
            ->label('Deshacer')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('danger')
            ->size('sm')
            ->link()
            ->modalHeading('Deshacer sello')
            ->modalDescription('El sello deja de contar. Si con él se completó un café gratis que no se ha usado, ese cupón se anula.')
            ->modalSubmitActionLabel('Deshacer sello')
            ->schema([
                TextInput::make('reason')->label('Motivo')->placeholder('Ej. se registró dos veces')->required()->maxLength(200),
            ])
            ->action(function (array $data, array $arguments) {
                $stamp = Stamp::where('customer_id', $this->customerId)->find($arguments['stamp'] ?? 0);
                if (! $stamp) {
                    return;
                }
                Loyalty::voidStamp($stamp, auth()->id(), $data['reason']);
                Notification::make()->success()->title('Sello deshecho')->send();
            });
    }

    public function undoRedemptionAction(): Action
    {
        return Action::make('undoRedemption')
            ->label('Deshacer canje')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('danger')
            ->size('sm')
            ->link()
            ->modalHeading('Deshacer canje')
            ->modalDescription('El cupón vuelve a estar disponible (si no ha vencido) y el pedido del canje se cancela.')
            ->modalSubmitActionLabel('Deshacer canje')
            ->schema([
                TextInput::make('reason')->label('Motivo')->placeholder('Ej. se canjeó por error')->required()->maxLength(200),
            ])
            ->action(function (array $data, array $arguments) {
                $reward = Reward::where('customer_id', $this->customerId)->find($arguments['reward'] ?? 0);
                if (! $reward) {
                    return;
                }
                Loyalty::undoRedemption($reward, auth()->id(), $data['reason']);
                Notification::make()->success()->title('Canje deshecho')->send();
            });
    }

    public function resetPinAction(): Action
    {
        return self::makeResetPinAction(fn () => $this->customer());
    }

    /** Borrar NIP: the customer creates a new one by signing up again with the same phone */
    public static function makeResetPinAction(\Closure $customer): Action
    {
        return Action::make('resetPin')
            ->label('Borrar NIP')
            ->icon(Heroicon::OutlinedKey)
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading('Borrar NIP')
            ->modalDescription('Úsalo si el cliente olvidó su NIP. Su sesión se cierra en todos sus teléfonos y vuelve a crear su tarjeta en /tarjeta con el mismo celular: sus sellos y cupones se quedan.')
            ->modalSubmitActionLabel('Borrar NIP')
            ->visible(fn () => (bool) $customer()?->pin)
            ->action(function () use ($customer) {
                $c = $customer();
                if (! $c) {
                    return;
                }
                $c->forceFill(['pin' => null, 'registered_at' => null, 'remember_token' => null])->save();
                Loyalty::log($c->id, auth()->id(), 'pin_reset');
                Notification::make()->success()->title('NIP borrado')->body('Que vuelva a crear su tarjeta con el mismo celular.')->send();
            });
    }

    /** "Latte vainilla · Vaso frío ($40)" for every presentación, available ones first */
    public static function drinkOptions(): array
    {
        return MenuItemVariant::with('menuItem')->get()
            ->sortBy(fn (MenuItemVariant $v) => [! $v->available, $v->menuItem?->sort ?? 0, $v->menuItem?->name])
            ->mapWithKeys(fn (MenuItemVariant $v) => [$v->id => ($v->menuItem?->name ?? 'Producto').' · '.$v->presentationLabel().' ('.OrderTotals::format($v->price).')'])
            ->all();
    }

    private function allowSearch(): bool
    {
        $ok = RateLimiter::attempt('lealtad-buscar:'.auth()->id(), self::SEARCHES_PER_MINUTE, fn () => true, 60);
        if (! $ok) {
            $this->searchError = 'Demasiadas búsquedas. Espera un minuto.';
        }

        return (bool) $ok;
    }

    /** "Sello deshecho: se registró dos veces" */
    public static function logLabel(LoyaltyLog $entry): string
    {
        return $entry->label().($entry->details ? ': '.$entry->details : '');
    }
}
