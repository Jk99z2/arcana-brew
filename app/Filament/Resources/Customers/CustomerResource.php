<?php

namespace App\Filament\Resources\Customers;

use App\Filament\Pages\Lealtad;
use App\Filament\Resources\Customers\Pages\CreateCustomer;
use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\RelationManagers\OrdersRelationManager;
use App\Filament\Resources\Customers\RelationManagers\PaymentsRelationManager;
use App\Filament\Resources\Payments\PaymentFields;
use App\Models\Customer;
use App\Models\Payment;
use App\Support\Ledger;
use App\Support\OrderTotals;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Clientes, with their balance (fiado). Not in the Historial, like orders. A customer with
 * orders or cobros can't be deleted, only switched off.
 */
class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $modelLabel = 'cliente';

    protected static ?string $pluralModelLabel = 'clientes';

    protected static ?string $navigationLabel = 'Clientes';

    protected static ?string $slug = 'clientes';

    protected static ?int $navigationSort = -2;

    protected static ?string $recordTitleAttribute = 'name';

    public static function canDelete(Model $record): bool
    {
        return ! $record->orders()->exists() && ! $record->payments()->exists();
    }

    public static function getNavigationBadge(): ?string
    {
        $owing = Customer::where('balance', '>', 0)->count();

        return $owing > 0 ? (string) $owing : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Deben';
    }

    /** Registrar abono: a payment to the account, applied to their orders oldest first */
    public static function abonoAction(): Action
    {
        return Action::make('abono')
            ->label('Registrar abono')
            ->icon(Heroicon::OutlinedBanknotes)
            ->color('primary')
            ->modalHeading(fn (Customer $record) => "Abono de {$record->name}")
            ->modalDescription(fn (Customer $record) => $record->balanceLabel().'. El abono paga sus pedidos del más viejo al más nuevo; si sobra, queda a su favor.')
            ->modalSubmitActionLabel('Registrar abono')
            ->schema(fn (Customer $record) => PaymentFields::make(defaultAmount: $record->owes() ? OrderTotals::money(OrderTotals::cents($record->balance)) : null))
            ->action(function (Customer $record, array $data) {
                $payment = Ledger::record($data + ['customer_id' => $record->id]);
                $record->refresh();
                Notification::make()->success()
                    ->title('Abono registrado: '.OrderTotals::format($payment->amount))
                    ->body("{$record->name} · ".$record->balanceLabel())
                    ->send();
            });
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(CustomerFields::make(withActive: true))->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->withCount(['orders as orders_count' => fn ($q) => $q->where('status', 'entregado')])
                ->withSum(['orders as sold_total' => fn ($q) => $q->where('status', 'entregado')], 'total')
                ->withMax('orders as last_order_at', 'created_at')
                ->withLoyalty())
            ->defaultSort('name')
            ->emptyStateHeading('Aún no hay clientes')
            ->emptyStateDescription('Agrégalos aquí o desde «Nuevo pedido».')
            ->columns([
                TextColumn::make('name')
                    ->label('Nombre')
                    ->searchable()
                    ->sortable()
                    ->description(fn (Customer $record) => $record->area),
                TextColumn::make('phone')
                    ->label('Teléfono')
                    ->placeholder('—')
                    ->searchable()
                    ->toggleable(),
                // Tarjeta de lealtad: signed up at /tarjeta or not, and where their card is
                TextColumn::make('registered_at')
                    ->label('Tarjeta')
                    ->badge()
                    ->state(fn (Customer $record) => $record->hasCard() ? 'Con tarjeta' : 'Sin tarjeta')
                    ->color(fn (Customer $record) => $record->hasCard() ? 'success' : 'gray')
                    ->description(fn (Customer $record) => $record->hasCard() || $record->live_stamps > 0 ? $record->loyaltyLabel() : null)
                    ->url(fn (Customer $record) => Lealtad::getUrl(['cliente' => $record->id]))
                    ->sortable(),
                TextColumn::make('balance')
                    ->label('Saldo')
                    ->formatStateUsing(fn (Customer $record) => $record->balanceLabel())
                    ->color(fn (Customer $record) => match (true) {
                        $record->owes() => 'danger',
                        OrderTotals::cents($record->balance) < 0 => 'success',
                        default => 'gray',
                    })
                    ->weight(fn (Customer $record) => $record->owes() ? 'bold' : null)
                    ->description(fn (Customer $record) => $record->owes() && $record->owing_since
                        ? 'desde el '.$record->owing_since->locale('es')->isoFormat('D [de] MMM')
                        : null)
                    ->sortable()
                    ->alignEnd()
                    ->summarize(Sum::make()
                        ->label('Deben en total')
                        ->query(fn ($query) => $query->where('balance', '>', 0))
                        ->formatStateUsing(fn ($state) => OrderTotals::format($state ?? 0))),
                TextColumn::make('credit_limit')
                    ->label('Límite')
                    ->formatStateUsing(fn ($state) => OrderTotals::format($state))
                    ->placeholder('—')
                    ->alignEnd()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('orders_count')
                    ->label('Pedidos entregados')
                    ->numeric()
                    ->sortable()
                    ->alignEnd(),
                TextColumn::make('sold_total')
                    ->label('Total comprado')
                    ->formatStateUsing(fn ($state) => OrderTotals::format($state ?? 0))
                    ->default(0)
                    ->sortable()
                    ->alignEnd(),
                TextColumn::make('last_order_at')
                    ->label('Último pedido')
                    ->since()
                    ->placeholder('—')
                    ->sortable(),
                ToggleColumn::make('active')
                    ->label('Activo'),
            ])
            ->filters([
                TernaryFilter::make('active')
                    ->label('Estado')
                    ->trueLabel('Activos')
                    ->falseLabel('Inactivos'),
                TernaryFilter::make('card')
                    ->label('Tarjeta de lealtad')
                    ->trueLabel('Con tarjeta')
                    ->falseLabel('Sin tarjeta')
                    ->queries(
                        true: fn (Builder $query) => $query->withCard(),
                        false: fn (Builder $query) => $query->withoutCard(),
                    ),
            ])
            ->recordActions([
                self::abonoAction()->hiddenLabel()->tooltip('Registrar abono'),
                EditAction::make(),
                DeleteAction::make()->visible(fn (Customer $record) => self::canDelete($record)),
            ]);
    }

    public static function getRelations(): array
    {
        return [OrdersRelationManager::class, PaymentsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomers::route('/'),
            'create' => CreateCustomer::route('/create'),
            'edit' => EditCustomer::route('/{record}/edit'),
        ];
    }
}
