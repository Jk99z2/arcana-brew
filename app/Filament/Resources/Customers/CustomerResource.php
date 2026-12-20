<?php

namespace App\Filament\Resources\Customers;

use App\Filament\Resources\Customers\Pages\CreateCustomer;
use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\RelationManagers\OrdersRelationManager;
use App\Models\Customer;
use App\Support\OrderTotals;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Clientes. Not in the Historial, like orders. A customer with orders can't be deleted, only switched off. */
class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $modelLabel = 'cliente';

    protected static ?string $pluralModelLabel = 'clientes';

    protected static ?string $navigationLabel = 'Clientes';

    protected static ?string $slug = 'clientes';

    protected static ?int $navigationSort = -1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function canDelete(Model $record): bool
    {
        return ! $record->orders()->exists();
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
                ->withMax('orders as last_order_at', 'created_at'))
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
                    ->toggleable(),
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
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->visible(fn (Customer $record) => self::canDelete($record)),
            ]);
    }

    public static function getRelations(): array
    {
        return [OrdersRelationManager::class];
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
