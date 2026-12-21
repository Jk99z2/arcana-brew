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
        $this->form->fill(['source' => 'panel', 'payment_method' => 'efectivo']);
    }

    protected function existingOrder(): ?Order
    {
        return null;
    }

    /** Back to an empty caja for the next sale */
    protected function afterSave(Order $order, bool $delivered, bool $paid = false): void
    {
        $this->notifySaved($order, ($paid ? 'Entregado y pagado: ' : ($delivered ? 'Entregado, paga después: ' : 'Pedido registrado: ')).$order->code);
        $this->redirect(OrderResource::getUrl('create'));
    }
}
