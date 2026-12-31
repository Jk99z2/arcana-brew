<?php

namespace App\Filament\Resources\Orders;

use App\Filament\Resources\Orders\Pages\CreateOrder;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\Payments\PaymentFields;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Support\Ledger;
use App\Support\OrderBook;
use App\Support\OrderTotals;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Pedidos: taken in the admin with the caja (CreateOrder). Never deleted, only cancelled with
 * a reason. Not in the Historial: each order keeps who took it and who cancelled it and why.
 */
class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static ?string $modelLabel = 'pedido';

    protected static ?string $pluralModelLabel = 'pedidos';

    protected static ?string $navigationLabel = 'Pedidos';

    protected static ?string $slug = 'pedidos';

    protected static ?int $navigationSort = -3;

    protected static ?string $recordTitleAttribute = 'code';

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    /** Nuevo, Listo and Entregado; not cancelled orders or free coffee canjes (OrderBook::lockedReason) */
    public static function canEdit(Model $record): bool
    {
        return $record instanceof Order && OrderBook::lockedReason($record) === null;
    }

    public static function getNavigationBadge(): ?string
    {
        $open = Order::open()->count();

        return $open > 0 ? (string) $open : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Por entregar';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['items', 'creator']))
            ->defaultSort('created_at', 'desc')
            // Pedidos en línea arrive on their own: the list checks for them every 10 seconds
            ->poll('10s')
            ->emptyStateHeading('No hay pedidos aquí')
            ->emptyStateDescription('Registra uno con «Nuevo pedido».')
            ->recordUrl(fn (Order $record) => self::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('code')
                    ->label('Código')
                    ->searchable()
                    ->weight('bold')
                    ->description(fn (Order $record) => $record->created_at?->locale('es')->isoFormat('D MMM, h:mm a')),
                TextColumn::make('customer_name')
                    ->label('Cliente')
                    ->state(fn (Order $record) => $record->customerLabel())
                    ->searchable(query: fn (Builder $query, string $search) => $query->where('customer_name', 'like', "%{$search}%"))
                    ->description(fn (Order $record) => match ($record->source) {
                        'whatsapp' => 'WhatsApp',
                        'web' => 'En línea'.($record->phoneLabel() ? ' · '.$record->phoneLabel() : ''),
                        default => null,
                    }),
                TextColumn::make('items_summary')
                    ->label('Pedido')
                    ->state(fn (Order $record) => $record->items->map->summary()->all())
                    ->listWithLineBreaks()
                    ->limitList(4)
                    ->expandableLimitedList(),
                TextColumn::make('total')
                    ->label('Total')
                    ->formatStateUsing(fn ($state) => OrderTotals::format($state))
                    ->alignEnd()
                    ->description(fn (Order $record) => OrderTotals::cents($record->discount) > 0 ? 'Promo −'.OrderTotals::format($record->discount) : null)
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => Order::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => Order::STATUS_COLORS[$state] ?? 'gray')
                    ->description(fn (Order $record) => $record->status === 'cancelado' ? $record->cancel_reason : null),
                TextColumn::make('paid')
                    ->label('Pago')
                    ->badge()
                    ->state(fn (Order $record) => $record->paymentLabel())
                    ->color(fn (Order $record) => $record->paymentColor()),
                TextColumn::make('creator.name')
                    ->label('Registró')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('source')
                    ->label('Cómo llegó')
                    ->options(Order::SOURCES),
                SelectFilter::make('customer_id')
                    ->label('Cliente')
                    ->relationship('customer', 'name')
                    ->searchable()
                    ->preload(),
            ])
            ->recordActions([
                self::readyAction(),
                self::deliverAction(),
                self::deliverPaidAction(),
                self::chargeAction(onlyDelivered: true),
                self::editPaymentAction(),
                self::editAction(),
                self::cancelAction(),
                ViewAction::make()->hiddenLabel()->tooltip('Ver'),
            ])
            ->toolbarActions([
                BulkAction::make('deliverMany')
                    ->label('Marcar entregados')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalDescription('Los pedidos que todavía no estaban entregados quedan como entregados ahora.')
                    ->action(function (Collection $records) {
                        $count = 0;
                        foreach ($records as $order) {
                            if ($order->isOpen()) {
                                $order->markDelivered();
                                $count++;
                            }
                        }
                        Notification::make()->success()->title($count === 1 ? '1 pedido entregado' : "{$count} pedidos entregados")->send();
                    })
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('chargeMany')
                    ->label('Cobrar seleccionados')
                    ->icon(Heroicon::OutlinedBanknotes)
                    ->color('primary')
                    ->modalHeading('Cobrar los pedidos seleccionados')
                    ->modalDescription('Se cobra lo que falta de cada pedido, con la forma de pago que elijas y a tu nombre. Los pagados y los cancelados se saltan.')
                    ->modalSubmitActionLabel('Cobrar')
                    ->schema([PaymentFields::method(), PaymentFields::reference()])
                    ->action(function (Collection $records, array $data) {
                        $count = 0;
                        $sum = 0;
                        foreach ($records as $order) {
                            if ($order->status === 'cancelado') {
                                continue;
                            }
                            $payment = Ledger::payRemaining($order, $data['method'], $data['reference'] ?? null);
                            if ($payment) {
                                $count++;
                                $sum += OrderTotals::cents($payment->amount);
                            }
                        }
                        Notification::make()->success()
                            ->title($count === 1 ? '1 pedido cobrado' : "{$count} pedidos cobrados")
                            ->body($count > 0 ? OrderTotals::format(OrderTotals::money($sum)).' en '.mb_strtolower(Payment::METHODS[$data['method']]) : null)
                            ->send();
                    })
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                Grid::make(['default' => 2, 'md' => 5])->schema([
                    TextEntry::make('status')
                        ->label('Estado')
                        ->badge()
                        ->formatStateUsing(fn (string $state) => Order::STATUSES[$state] ?? $state)
                        ->color(fn (string $state) => Order::STATUS_COLORS[$state] ?? 'gray'),
                    TextEntry::make('customer')
                        ->label('Cliente')
                        ->state(fn (Order $record) => $record->customerLabel()),
                    TextEntry::make('total')
                        ->label('Total')
                        ->formatStateUsing(fn ($state) => OrderTotals::format($state))
                        ->weight('bold'),
                    TextEntry::make('paid')
                        ->label('Pago')
                        ->badge()
                        ->state(fn (Order $record) => $record->paymentLabel())
                        ->color(fn (Order $record) => $record->paymentColor()),
                    TextEntry::make('source')
                        ->label('Cómo llegó')
                        ->formatStateUsing(fn (string $state) => Order::SOURCES[$state] ?? $state),
                ]),
            ]),
            Section::make('Productos')->schema([
                TextEntry::make('lines')
                    ->hiddenLabel()
                    ->state(fn (Order $record) => $record->items->map(fn ($item) => $item->summary()
                        .' — '.OrderTotals::format($item->gross())
                        .($item->qty > 1 ? ' ('.OrderTotals::format($item->unit_price).' c/u)' : '')
                        .($item->priceEdited() ? ' · precio cambiado a mano (menú: '.OrderTotals::format($item->list_price).')' : ''))
                        ->all())
                    ->listWithLineBreaks()
                    ->bulleted(),
                TextEntry::make('promotions_list')
                    ->label('Promociones')
                    ->state(fn (Order $record) => $record->promotions->map(fn ($promo) => $promo->label().' — −'.OrderTotals::format($promo->amount))
                        ->push('Subtotal '.OrderTotals::format($record->subtotal()).' · descuento −'.OrderTotals::format($record->discount).' · total '.OrderTotals::format($record->total))
                        ->all())
                    ->listWithLineBreaks()
                    ->visible(fn (Order $record) => $record->promotions->isNotEmpty()),
                TextEntry::make('coupon_code')
                    ->label('Cupón')
                    ->visible(fn (Order $record) => filled($record->coupon_code) && $record->promotions->isEmpty()),
                TextEntry::make('promos_off')
                    ->hiddenLabel()
                    ->state('Guardado «Sin promociones».')
                    ->visible(fn (Order $record) => $record->promos_off),
            ]),
            Section::make('Cobros')
                ->visible(fn (Order $record) => $record->allocations()->exists())
                ->schema([
                    TextEntry::make('payments_list')
                        ->hiddenLabel()
                        ->state(fn (Order $record) => $record->allocations()->with('payment.receiver')->get()
                            ->sortBy(fn (PaymentAllocation $a) => $a->payment->paid_at)
                            ->map(fn (PaymentAllocation $a) => self::allocationLine($a, $record))
                            ->values()->all())
                        ->listWithLineBreaks()
                        ->bulleted(),
                ]),
            Section::make('Detalles')->schema([
                Grid::make(['default' => 1, 'md' => 2])->schema([
                    TextEntry::make('notes')->label('Notas')->placeholder('Sin notas'),
                    TextEntry::make('customer_phone')
                        ->label('Celular')
                        ->state(fn (Order $record) => $record->phoneLabel())
                        ->url(fn (Order $record) => $record->customer_phone ? 'https://wa.me/52'.$record->customer_phone : null, shouldOpenInNewTab: true)
                        ->helperText('Toca para escribirle por WhatsApp.')
                        ->visible(fn (Order $record) => filled($record->customer_phone)),
                    TextEntry::make('tracking')
                        ->label('Página del cliente')
                        ->state(fn (Order $record) => $record->pushSubscriptions()->exists()
                            ? 'Tiene avisos activados: le llega un aviso al marcarlo Listo, al cancelarlo o si cambias sus productos.'
                            : 'Sin avisos: el cliente ve los cambios si tiene abierta la página de su pedido.')
                        ->visible(fn (Order $record) => $record->isOnline()),
                    TextEntry::make('created_at')
                        ->label('Registrado')
                        ->state(fn (Order $record) => $record->created_at?->locale('es')->isoFormat('D [de] MMMM, h:mm a')
                            .($record->creator ? ' por '.$record->creator->name : '')),
                    TextEntry::make('delivered_at')
                        ->label('Entregado')
                        ->state(fn (Order $record) => $record->delivered_at?->locale('es')->isoFormat('D [de] MMMM, h:mm a'))
                        ->visible(fn (Order $record) => $record->delivered_at !== null),
                    TextEntry::make('cancelled_at')
                        ->label('Cancelado')
                        ->state(fn (Order $record) => $record->cancelled_at?->locale('es')->isoFormat('D [de] MMMM, h:mm a')
                            .($record->canceller ? ' por '.$record->canceller->name : '')
                            .' · Motivo: '.$record->cancel_reason)
                        ->visible(fn (Order $record) => $record->status === 'cancelado'),
                ]),
            ]),
        ]);
    }

    /** "$45 · Efectivo · 20 dic, 10:30 · recibió Enrique (de un abono de $100)" */
    private static function allocationLine(PaymentAllocation $allocation, Order $order): string
    {
        $payment = $allocation->payment;
        $line = OrderTotals::format($allocation->amount)
            .' · '.(Payment::METHODS[$payment->method] ?? $payment->method)
            .' · '.$payment->paid_at->locale('es')->isoFormat('D MMM, h:mm a')
            .($payment->receiver ? ' · recibió '.$payment->receiver->name : '');

        if (! OrderTotals::same($allocation->amount, $payment->amount)) {
            $line .= ' (de '.($payment->order_id === $order->id ? 'un cobro' : 'un abono').' de '.OrderTotals::format($payment->amount).')';
        } elseif ($payment->order_id !== $order->id) {
            $line .= ' (abono a la cuenta)';
        }

        return $line;
    }

    /** «Entregado y pagado»: the common case, in one step */
    public static function deliverPaidAction(): Action
    {
        return Action::make('deliverPaid')
            ->label('Entregado y pagado')
            ->icon(Heroicon::OutlinedBanknotes)
            ->color('success')
            ->visible(fn (Order $record) => $record->isOpen())
            ->modalHeading(fn (Order $record) => "Entregar y cobrar {$record->code}")
            ->modalDescription(fn (Order $record) => OrderTotals::cents($record->remaining()) > 0
                ? 'Queda entregado y se cobra lo que falta: '.OrderTotals::format($record->remaining()).'.'
                : 'Ya está pagado: solo queda entregado.')
            ->modalSubmitActionLabel('Entregado y pagado')
            ->schema([PaymentFields::method(), PaymentFields::reference()])
            ->action(function (Order $record, array $data) {
                $payment = Ledger::deliverAndPay($record, $data['method'], $data['reference'] ?? null);
                Notification::make()->success()
                    ->title("{$record->code} entregado y pagado")
                    ->body($payment ? OrderTotals::format($payment->amount).' en '.mb_strtolower(Payment::METHODS[$payment->method]) : null)
                    ->send();
            });
    }

    /** Cobrar: all or part of what's left. With a customer, more than that stays in their favor. */
    public static function chargeAction(bool $onlyDelivered = false): Action
    {
        return Action::make('charge')
            ->label('Cobrar')
            ->icon(Heroicon::OutlinedBanknotes)
            ->color('primary')
            // In the table, open orders already have «Entregado y pagado»
            ->visible(fn (Order $record) => ($onlyDelivered ? $record->status === 'entregado' : $record->status !== 'cancelado')
                && OrderTotals::cents($record->remaining()) > 0)
            ->modalHeading(fn (Order $record) => "Cobrar {$record->code}")
            ->modalDescription(fn (Order $record) => $record->customerLabel().' · total '.OrderTotals::format($record->total)
                .(OrderTotals::cents($record->paid) > 0 ? ', pagado '.OrderTotals::format($record->paid) : '')
                .', falta '.OrderTotals::format($record->remaining()).'.')
            ->modalSubmitActionLabel('Registrar cobro')
            ->schema(fn (Order $record) => PaymentFields::make(
                defaultAmount: $record->remaining(),
                maxAmount: $record->customer_id ? null : $record->remaining(),
                amountHelp: $record->customer_id
                    ? 'Si paga de más, lo que sobra queda a su favor y se aplica a sus otros pedidos.'
                    : 'Puede ser una parte; sin cliente no puede pasar de lo que falta.',
            ))
            ->action(function (Order $record, array $data) {
                $payment = Ledger::record($data + ['order_id' => $record->id]);
                $record->refresh();
                Notification::make()->success()
                    ->title('Cobro registrado: '.OrderTotals::format($payment->amount))
                    ->body("{$record->code} · ".$record->paymentLabel())
                    ->send();
            });
    }

    /** Editar: the caja with the order's lines. Between Cobrar and Cancelar. */
    public static function editAction(): Action
    {
        return Action::make('edit')
            ->label('Editar')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('gray')
            ->visible(fn (Order $record) => self::canEdit($record))
            ->url(fn (Order $record) => self::getUrl('edit', ['record' => $record]));
    }

    /** The order's own cobros that «Editar cobro» can change, newest first */
    private static function editablePayments(Order $order): Collection
    {
        if ($order->status === 'cancelado' && ! $order->customer_id) {
            return collect();
        }

        return $order->payments()->valid()->orderByDesc('paid_at')->orderByDesc('id')->get();
    }

    /**
     * «Editar cobro»: change the amount (a partial payment that was really more or less), the
     * method, reference or date of a cobro taken for this order. Ledger::correct annuls the old
     * one («Corregido: …») and records the new one, so Cobros keeps both.
     */
    public static function editPaymentAction(): Action
    {
        return Action::make('editPayment')
            ->label('Editar cobro')
            ->icon(Heroicon::OutlinedPencil)
            ->color('gray')
            ->visible(fn (Order $record) => self::editablePayments($record)->isNotEmpty())
            ->modalHeading(fn (Order $record) => "Editar cobro de {$record->code}")
            ->modalDescription(fn (Order $record) => $record->customerLabel().' · total '.OrderTotals::format($record->total)
                .', pagado '.OrderTotals::format($record->paid)
                .(OrderTotals::cents($record->remaining()) > 0 ? ', falta '.OrderTotals::format($record->remaining()) : '')
                .'. El cobro anterior queda anulado en Cobros, con lo que cambió, y el nuevo sigue a nombre de quien lo recibió.')
            ->modalSubmitActionLabel('Guardar cobro')
            ->fillForm(fn (Order $record) => PaymentFields::fillFrom(self::editablePayments($record)->first()))
            ->schema(fn (Order $record) => [
                Select::make('payment_id')
                    ->label('Cobro')
                    ->options(self::editablePayments($record)->mapWithKeys(fn (Payment $p) => [$p->id => PaymentFields::label($p)])->all())
                    ->selectablePlaceholder(false)
                    ->required()
                    ->live()
                    ->afterStateUpdated(function ($state, Set $set) use ($record) {
                        $payment = self::editablePayments($record)->firstWhere('id', (int) $state);
                        if ($payment) {
                            foreach (PaymentFields::fillFrom($payment) as $key => $value) {
                                $set($key, $value);
                            }
                        }
                    })
                    ->visible(fn () => self::editablePayments($record)->count() > 1),
                ...PaymentFields::correction(
                    $record->customer_id
                        ? 'Lo que pagó de verdad. Si es más de lo que falta, lo que sobra queda a su favor.'
                        : 'Lo que pagó de verdad. Sin cliente, los cobros no pueden pasar del total.'
                ),
            ])
            ->action(function (Order $record, array $data) {
                $payment = self::editablePayments($record)->firstWhere('id', (int) ($data['payment_id'] ?? 0))
                    ?? self::editablePayments($record)->first();
                $new = Ledger::correct($payment, $data, auth()->id());
                $record->refresh();

                if ($new->is($payment)) {
                    Notification::make()->info()->title('Sin cambios')->body('El cobro quedó igual.')->send();

                    return;
                }
                Notification::make()->success()
                    ->title('Cobro corregido: '.OrderTotals::format($payment->amount).' → '.OrderTotals::format($new->amount))
                    ->body("{$record->code} · ".$record->paymentLabel())
                    ->send();
            });
    }

    public static function readyAction(): Action
    {
        return Action::make('ready')
            ->label('Listo')
            ->tooltip('Preparado, falta entregarlo')
            ->icon(Heroicon::OutlinedHandThumbUp)
            ->color('warning')
            ->visible(fn (Order $record) => $record->status === 'nuevo')
            ->action(function (Order $record) {
                $record->markReady();
                Notification::make()->success()->title("{$record->code} está listo")->send();
            });
    }

    public static function deliverAction(): Action
    {
        return Action::make('deliver')
            ->label('Entregado')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->visible(fn (Order $record) => $record->isOpen())
            ->action(function (Order $record) {
                $record->markDelivered();
                Notification::make()->success()->title("{$record->code} entregado")->send();
            });
    }

    public static function cancelAction(): Action
    {
        return Action::make('cancel')
            ->label('Cancelar')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->visible(fn (Order $record) => $record->status !== 'cancelado')
            ->modalHeading(fn (Order $record) => "Cancelar el pedido {$record->code}")
            ->modalDescription(fn (Order $record) => 'El pedido no se borra: queda como cancelado, con el motivo, y no cuenta en las ventas. Esto no se puede deshacer.'
                .(OrderTotals::cents($record->paid) > 0
                    ? ($record->customer_id
                        ? ' Lo cobrado ('.OrderTotals::format($record->paid).') queda a favor del cliente y se aplica a sus otros pedidos.'
                        : ' Tiene '.OrderTotals::format($record->paid).' cobrado: si devuelves el dinero, anula el cobro en Cobros.')
                    : ''))
            ->modalSubmitActionLabel('Cancelar pedido')
            ->modalCancelActionLabel('No cancelar')
            ->schema([
                Textarea::make('reason')
                    ->label('Motivo')
                    ->placeholder('Ej. el cliente ya no lo quiso, se registró dos veces…')
                    ->required()
                    ->maxLength(255)
                    ->rows(2),
            ])
            ->action(function (Order $record, array $data) {
                $record->cancel($data['reason'], auth()->id());
                Notification::make()->success()->title("{$record->code} cancelado")->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'create' => CreateOrder::route('/nuevo'),
            'view' => ViewOrder::route('/{record}'),
            'edit' => EditOrder::route('/{record}/editar'),
        ];
    }
}
