<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    public function getTitle(): string
    {
        return 'Pedido '.$this->getRecord()->code;
    }

    protected function getHeaderActions(): array
    {
        return [
            OrderResource::readyAction(),
            OrderResource::deliverAction(),
            OrderResource::deliverPaidAction(),
            OrderResource::chargeAction(),
            Action::make('edit')
                ->label('Editar')
                ->icon(Heroicon::OutlinedPencilSquare)
                ->color('gray')
                ->visible(fn (Order $record) => $record->isOpen())
                ->url(fn (Order $record) => OrderResource::getUrl('edit', ['record' => $record])),
            OrderResource::cancelAction(),
        ];
    }
}
