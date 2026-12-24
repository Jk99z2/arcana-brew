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

    /** Opening an online order (also from its aviso) counts as seeing it (Avisos de pedidos) */
    public function mount(int|string $record): void
    {
        parent::mount($record);

        $order = $this->getRecord();
        if ($order->source === 'web' && $order->seen_at === null) {
            Order::markSeen($order->id, auth()->id());
        }
    }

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
