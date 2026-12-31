<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use Filament\Resources\Pages\ViewRecord;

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
            OrderResource::editPaymentAction(),
            OrderResource::editAction(),
            OrderResource::cancelAction(),
        ];
    }
}
