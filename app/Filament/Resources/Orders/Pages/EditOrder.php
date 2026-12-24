<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Support\OrderTotals;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;

/** Only orders still to deliver can be changed; a delivered one is cancelled and taken again. */
class EditOrder extends RegisterOrder
{
    use InteractsWithRecord;

    protected static ?string $breadcrumb = 'Editar';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        if (! $this->record->isOpen()) {
            Notification::make()->warning()->title('Este pedido ya no se puede editar')
                ->body('Está '.mb_strtolower(Order::STATUSES[$this->record->status]).'. Si hay un error, cancélalo con el motivo y registra uno nuevo.')
                ->send();
            $this->redirect(OrderResource::getUrl('view', ['record' => $this->record]));

            return;
        }

        $this->form->fill($this->record->only(['customer_id', 'customer_name', 'source', 'notes']));
        $this->coupon = (string) $this->record->coupon_code;
        $this->promosOff = (bool) $this->record->promos_off;

        foreach ($this->record->items as $item) {
            $this->lines['i'.$item->id] = [
                'item_id' => $item->id,
                'variant_id' => $item->menu_item_variant_id,
                'name' => $item->name,
                'presentation' => $item->presentationLabel(),
                'list_price' => $item->list_price !== null ? OrderTotals::money(OrderTotals::cents($item->list_price)) : null,
                'qty' => $item->qty,
                'unit_price' => OrderTotals::money(OrderTotals::cents($item->unit_price)),
            ];
        }
    }

    public function getTitle(): string
    {
        return 'Editar pedido '.$this->record->code;
    }

    protected function existingOrder(): ?Order
    {
        return $this->record;
    }

    protected function afterSave(Order $order, bool $delivered, bool $paid = false): void
    {
        $this->notifySaved($order, 'Cambios guardados: '.$order->code);
        $this->redirect(OrderResource::getUrl('view', ['record' => $order]));
    }
}
