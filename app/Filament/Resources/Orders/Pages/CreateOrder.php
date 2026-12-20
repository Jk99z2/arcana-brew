<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;

class CreateOrder extends RegisterOrder
{
    protected static ?string $title = 'Nuevo pedido';

    protected static ?string $breadcrumb = 'Nuevo';

    public function mount(): void
    {
        $this->form->fill(['source' => 'panel']);
    }

    protected function existingOrder(): ?Order
    {
        return null;
    }

    /** Back to an empty caja for the next sale */
    protected function afterSave(Order $order, bool $delivered): void
    {
        $this->notifySaved($order, ($delivered ? 'Entregado: ' : 'Pedido registrado: ').$order->code);
        $this->redirect(OrderResource::getUrl('create'));
    }
}
