<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pasteWhatsApp')
                ->label('Pegar de WhatsApp')
                ->icon(Heroicon::OutlinedClipboardDocumentList)
                ->color('gray')
                ->url(OrderResource::getUrl('create', ['action' => 'pasteWhatsApp'])),
            Action::make('new')
                ->label('Nuevo pedido')
                ->icon(Heroicon::OutlinedPlus)
                ->url(OrderResource::getUrl('create')),
        ];
    }

    public function getTabs(): array
    {
        return [
            'hoy' => Tab::make('Hoy')
                ->modifyQueryUsing(fn (Builder $query) => $query->today())
                ->badge(fn () => Order::today()->where('status', '!=', 'cancelado')->count() ?: null),
            'por_entregar' => Tab::make('Por entregar')
                ->modifyQueryUsing(fn (Builder $query) => $query->open())
                ->badge(fn () => Order::open()->count() ?: null)
                ->badgeColor('warning'),
            'por_cobrar' => Tab::make('Por cobrar')
                ->modifyQueryUsing(fn (Builder $query) => $query->toCollect())
                ->badge(fn () => Order::toCollect()->count() ?: null)
                ->badgeColor('danger'),
            'todos' => Tab::make('Todos'),
            'cancelados' => Tab::make('Cancelados')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'cancelado')),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'hoy';
    }
}
