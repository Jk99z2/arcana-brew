<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Models\Payment;
use App\Support\OrderBook;
use App\Support\OrderTotals;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;

/**
 * Nuevo, Listo and Entregado orders can be changed. A delivered one keeps its delivery day,
 * and its cobros, balance and sellos follow the new total. Cancelled orders and canjes can't.
 */
class EditOrder extends RegisterOrder
{
    use InteractsWithRecord;

    protected static ?string $breadcrumb = 'Editar';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        if ($why = OrderBook::lockedReason($this->record)) {
            Notification::make()->warning()->title('Este pedido ya no se puede editar')->body($why)->send();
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

    protected function editNote(): ?string
    {
        $order = $this->record;
        $paid = OrderTotals::cents($order->paid);

        return collect([
            $order->status === 'entregado'
                ? 'Ya está entregado ('.$order->delivered_at?->locale('es')->isoFormat('D MMM').'): sigue contando en las ventas de ese día.'
                : null,
            $paid > 0
                ? 'Ya se cobraron '.OrderTotals::format($order->paid).'. Si cambia el total, lo que falta se recalcula solo; para cambiar lo que pagó, usa «Editar cobro».'
                : null,
        ])->filter()->implode(' ') ?: null;
    }

    protected function afterSave(Order $order, bool $delivered, bool $paid = false): void
    {
        $this->notifySaved($order, 'Cambios guardados: '.$order->code);

        // The new total is below what was charged
        $charged = OrderTotals::cents(Payment::valid()->where('order_id', $order->id)->sum('amount'));
        $over = $charged - OrderTotals::cents($order->total);
        if ($over > 0) {
            Notification::make()->warning()->persistent()
                ->title('Se cobró más que el nuevo total')
                ->body($order->customer_id
                    ? 'Se cobraron '.OrderTotals::format(OrderTotals::money($charged)).' y el total ahora es '.OrderTotals::format($order->total).': los '.OrderTotals::format(OrderTotals::money($over)).' de más quedan a favor de '.$order->customerLabel().'. Si le devolviste el dinero, usa «Editar cobro».'
                    : 'Se cobraron '.OrderTotals::format(OrderTotals::money($charged)).' y el total ahora es '.OrderTotals::format($order->total).'. Si devolviste la diferencia, usa «Editar cobro» y deja el cobro en '.OrderTotals::format($order->total).'.')
                ->send();
        }

        $this->redirect(OrderResource::getUrl('view', ['record' => $order]));
    }
}
