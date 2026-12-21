<?php

namespace App\Filament\Resources\Customers\RelationManagers;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Support\OrderTotals;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** The customer's orders, read only (orders are changed in Pedidos) */
class OrdersRelationManager extends RelationManager
{
    protected static string $relationship = 'orders';

    protected static ?string $title = 'Pedidos';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('items'))
            ->defaultSort('created_at', 'desc')
            ->recordUrl(fn (Order $record) => OrderResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('Sin pedidos todavía')
            ->columns([
                TextColumn::make('code')->label('Código')->weight('bold'),
                TextColumn::make('created_at')->label('Fecha')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('items_summary')->label('Pedido')
                    ->state(fn (Order $record) => $record->summary())
                    ->wrap(),
                TextColumn::make('total')->label('Total')->formatStateUsing(fn ($state) => OrderTotals::format($state))->alignEnd(),
                TextColumn::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn (string $state) => Order::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => Order::STATUS_COLORS[$state] ?? 'gray'),
                TextColumn::make('paid')->label('Pago')->badge()
                    ->state(fn (Order $record) => $record->paymentLabel())
                    ->color(fn (Order $record) => $record->paymentColor()),
            ]);
    }
}
