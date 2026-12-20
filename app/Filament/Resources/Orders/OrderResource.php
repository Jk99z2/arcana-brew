<?php

namespace App\Filament\Resources\Orders;

use App\Filament\Resources\Orders\Pages\CreateOrder;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\Order;
use App\Support\OrderTotals;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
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

    protected static ?int $navigationSort = -2;

    protected static ?string $recordTitleAttribute = 'code';

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return $record instanceof Order && $record->isOpen();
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
                    ->description(fn (Order $record) => $record->source === 'whatsapp' ? 'WhatsApp' : null),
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
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => Order::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => Order::STATUS_COLORS[$state] ?? 'gray')
                    ->description(fn (Order $record) => $record->status === 'cancelado' ? $record->cancel_reason : null),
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
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                Grid::make(['default' => 2, 'md' => 4])->schema([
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
                    TextEntry::make('source')
                        ->label('Cómo llegó')
                        ->formatStateUsing(fn (string $state) => Order::SOURCES[$state] ?? $state),
                ]),
            ]),
            Section::make('Productos')->schema([
                TextEntry::make('lines')
                    ->hiddenLabel()
                    ->state(fn (Order $record) => $record->items->map(fn ($item) => $item->summary()
                        .' — '.OrderTotals::format($item->line_total)
                        .($item->qty > 1 ? ' ('.OrderTotals::format($item->unit_price).' c/u)' : '')
                        .($item->priceEdited() ? ' · precio cambiado a mano (menú: '.OrderTotals::format($item->list_price).')' : ''))
                        ->all())
                    ->listWithLineBreaks()
                    ->bulleted(),
            ]),
            Section::make('Detalles')->schema([
                Grid::make(['default' => 1, 'md' => 2])->schema([
                    TextEntry::make('notes')->label('Notas')->placeholder('Sin notas'),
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
            ->modalDescription('El pedido no se borra: queda como cancelado, con el motivo, y no cuenta en las ventas. Esto no se puede deshacer.')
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
