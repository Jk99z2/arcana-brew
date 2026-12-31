<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\MenuItemVariant;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Promotion;
use App\Models\Reward;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves an order from the admin's caja. Only quantity and price come from the screen:
 * product, presentación, menu price and cost are copied from the menu when a line is first
 * added, and an edited order keeps the copies it already had.
 */
class OrderBook
{
    public const MAX_QTY = 99;

    public const MAX_PRICE = 9999;

    /**
     * @param  array  $data  customer_id, customer_name, source, notes, coupon_code and promos_off (left out:
     *                      the order keeps its own), and code (new orders only: the code of a pasted
     *                      WhatsApp message, used when no other order has it)
     * @param  array  $lines  each: item_id (existing line) or variant_id (new line), qty, unit_price
     */
    public static function save(array $data, array $lines, ?Order $order = null, bool $delivered = false): Order
    {
        if ($order && ($why = self::lockedReason($order))) {
            throw ValidationException::withMessages(['lines' => $why]);
        }

        $lines = array_values(array_filter($lines, fn ($l) => (int) ($l['qty'] ?? 0) > 0));
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Agrega al menos un producto.']);
        }
        foreach ($lines as $i => $line) {
            $qty = $line['qty'];
            $price = $line['unit_price'] ?? null;
            if (filter_var($qty, FILTER_VALIDATE_INT) === false || $qty < 1 || $qty > self::MAX_QTY) {
                throw ValidationException::withMessages(["lines.$i.qty" => 'La cantidad va de 1 a '.self::MAX_QTY.'.']);
            }
            if (! is_numeric($price) || $price < 0 || $price > self::MAX_PRICE || abs($price * 100 - round($price * 100)) > 1e-6) {
                throw ValidationException::withMessages(["lines.$i.unit_price" => 'Escribe un precio de $0 a $'.self::MAX_PRICE.', con hasta dos decimales.']);
            }
        }

        $customer = filled($data['customer_id'] ?? null) ? Customer::find($data['customer_id']) : null;
        if (filled($data['customer_id'] ?? null) && ! $customer) {
            throw ValidationException::withMessages(['customer_id' => 'Ese cliente ya no existe.']);
        }
        $source = array_key_exists($data['source'] ?? '', Order::SOURCES) ? $data['source'] : 'panel';

        // Cobros belong to the customer's account: an order that has them keeps its customer
        if ($order && (int) $order->customer_id !== (int) $customer?->id
            && ($order->payments()->exists() || $order->allocations()->exists())) {
            throw ValidationException::withMessages(['customer_id' => 'Este pedido ya tiene cobros, así que no se le puede cambiar el cliente. Si es otro cliente, cancélalo y regístralo de nuevo.']);
        }

        // Sellos belong to the customer who bought: a delivered order that earned them keeps its customer
        if ($order && $order->status === 'entregado' && (int) $order->customer_id !== (int) $customer?->id
            && $order->stamps()->whereNull('voided_at')->exists()) {
            throw ValidationException::withMessages(['customer_id' => 'Este pedido ya le dio sellos a '.$order->customerLabel().', así que no se le puede cambiar el cliente. Si es otro cliente, cancélalo y regístralo de nuevo.']);
        }
        $wasDelivered = $order?->status === 'entregado';
        $stampsBefore = $wasDelivered ? Loyalty::stampsFor($order) : 0;
        $customerBefore = $order?->customer_id;

        // What the customer sees of an online order, to tell them when the staff changes it
        $before = $order?->exists ? $order->total.'|'.$order->load('items')->summary() : null;

        $saved = DB::transaction(function () use ($data, $lines, $order, $delivered, $customer, $source) {
            $order ??= new Order;
            $existing = $order->exists ? $order->items()->get()->keyBy('id') : collect();

            // A pasted message keeps the code the page gave it, unless another order already has it
            if (! $order->exists && filled($data['code'] ?? null)) {
                $code = WhatsAppOrder::code((string) $data['code']);
                if ($code !== null && ! Order::where('code', $code)->exists()) {
                    $order->code = $code;
                }
            }

            $order->fill([
                'customer_id' => $customer?->id,
                // The customer's name as it is today; typed name for a counter sale
                'customer_name' => $customer?->name ?? (filled($data['customer_name'] ?? null) ? mb_substr(trim($data['customer_name']), 0, 120) : null),
                'source' => $source,
                'notes' => filled($data['notes'] ?? null) ? mb_substr(trim($data['notes']), 0, 2000) : null,
                'coupon_code' => array_key_exists('coupon_code', $data) ? Promotion::normalizeCode($data['coupon_code']) : $order->coupon_code,
                'promos_off' => array_key_exists('promos_off', $data) ? (bool) $data['promos_off'] : (bool) $order->promos_off,
            ]);
            $order->save();

            $keep = [];
            foreach ($lines as $sort => $line) {
                $item = isset($line['item_id']) ? $existing->get((int) $line['item_id']) : null;

                if (! $item) {
                    $variant = MenuItemVariant::with('menuItem')->find($line['variant_id'] ?? null);
                    if (! $variant) {
                        throw ValidationException::withMessages(["lines.$sort" => 'Una de las presentaciones ya no existe en el menú. Quítala y vuelve a agregarla.']);
                    }
                    $item = new OrderItem([
                        'menu_item_variant_id' => $variant->id,
                        'name' => $variant->menuItem?->name ?? 'Producto',
                        'temperature' => $variant->temperature,
                        'container' => $variant->container,
                        'list_price' => $variant->price,
                        'unit_cost' => $variant->cost,
                    ]);
                    $item->order()->associate($order);
                }

                $item->qty = (int) $line['qty'];
                $item->unit_price = OrderTotals::money(OrderTotals::cents($line['unit_price']));
                $item->line_total = OrderTotals::line($item->qty, $item->unit_price, $item->discount);
                $item->sort = $sort + 1;
                $item->save();
                $keep[] = $item->id;
            }

            // Lines taken out of an open order
            $order->items()->whereNotIn('id', $keep)->delete();
            Promotions::applyTo($order);
            OrderTotals::refresh($order);

            if ($delivered && $order->isOpen()) {
                $order->markDelivered();
            }

            return $order->fresh('items');
        });

        if ($before !== null && $before !== $saved->total.'|'.$saved->summary()) {
            OrderAlerts::orderEdited($saved);
        }

        // A delivered order edited: its sellos follow the new lines (Loyalty decides how many)
        if ($wasDelivered) {
            Loyalty::orderEdited($saved, $stampsBefore, $customerBefore);
        }

        return $saved;
    }

    /**
     * Why the order can't be edited, or null when it can. Nuevo, Listo and Entregado orders can;
     * a delivered one keeps its delivery day. Cancelled orders and free coffee canjes can't.
     */
    public static function lockedReason(Order $order): ?string
    {
        if ($order->status === 'cancelado') {
            return 'Este pedido está cancelado: ya no se puede cambiar. Si hay que cobrarlo, regístralo de nuevo.';
        }
        if (Reward::whereIn('order_item_id', $order->items()->pluck('id'))->exists()) {
            return 'Este pedido es el canje de un café gratis: no se puede editar. Si hubo un error, deshaz el canje en Lealtad.';
        }

        return null;
    }
}
