<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cobros y fiado. The only writer of payments, payment_allocations, orders.paid and the
 * customer's balance, so the admin, the tests and (later) the reports agree.
 *
 * How a customer's money is spread (rebalance), in whole centavos:
 * 1. a cobro taken for an order goes to that order first;
 * 2. whatever is left of every cobro (abonos, or more than the order needed) goes to their
 *    other orders, delivered ones first, oldest first, then the ones still to deliver;
 * 3. anything still left is money in their favor (a favor) and pays their next order.
 * Cancelled orders take nothing, so a cobro on a cancelled order flows to the rest.
 * A counter sale (no customer) only takes cobros made for it.
 */
class Ledger
{
    public const MAX_AMOUNT = 99999;

    /**
     * Records a cobro. $data: order_id (cobro for an order) or customer_id (abono a la cuenta),
     * amount, method, reference, paid_at (default now). Received by the logged-in partner.
     */
    public static function record(array $data, ?int $receivedBy = null): Payment
    {
        $amount = $data['amount'] ?? null;
        if (! is_numeric($amount) || $amount <= 0 || $amount > self::MAX_AMOUNT || abs($amount * 100 - round($amount * 100)) > 1e-6) {
            throw ValidationException::withMessages(['amount' => 'Escribe un monto de más de $0 y hasta $'.number_format(self::MAX_AMOUNT).', con hasta dos decimales.']);
        }
        $cents = OrderTotals::cents($amount);

        $method = $data['method'] ?? null;
        if (! array_key_exists((string) $method, Payment::METHODS)) {
            throw ValidationException::withMessages(['method' => 'Elige efectivo o transferencia.']);
        }

        $paidAt = filled($data['paid_at'] ?? null) ? Carbon::parse($data['paid_at']) : now();
        if ($paidAt->greaterThan(now()->addMinutes(5))) {
            throw ValidationException::withMessages(['paid_at' => 'La fecha del cobro no puede ser futura.']);
        }

        $order = null;
        $customer = null;
        if (filled($data['order_id'] ?? null)) {
            $order = Order::find($data['order_id']);
            if (! $order) {
                throw ValidationException::withMessages(['amount' => 'Ese pedido ya no existe.']);
            }
            if ($order->status === 'cancelado') {
                throw ValidationException::withMessages(['amount' => 'El pedido está cancelado: no se le puede cobrar.']);
            }
            $remaining = OrderTotals::cents($order->remaining());
            if ($remaining === 0) {
                throw ValidationException::withMessages(['amount' => "El pedido {$order->code} ya está pagado."]);
            }
            // A counter sale has no account to keep the change in
            if (! $order->customer_id && $cents > $remaining) {
                throw ValidationException::withMessages(['amount' => 'Este pedido no tiene cliente, así que el cobro no puede pasar de lo que falta ('.OrderTotals::format(OrderTotals::money($remaining)).').']);
            }
            $customer = $order->customer;
        } elseif (filled($data['customer_id'] ?? null)) {
            $customer = Customer::find($data['customer_id']);
            if (! $customer) {
                throw ValidationException::withMessages(['customer_id' => 'Ese cliente ya no existe.']);
            }
        } else {
            throw ValidationException::withMessages(['customer_id' => 'Elige el cliente que paga.']);
        }

        return DB::transaction(function () use ($data, $cents, $method, $paidAt, $order, $customer, $receivedBy) {
            $payment = Payment::create([
                'customer_id' => $customer?->id,
                'order_id' => $order?->id,
                'amount' => OrderTotals::money($cents),
                'method' => $method,
                'reference' => $method === 'transferencia' && filled($data['reference'] ?? null) ? mb_substr(trim($data['reference']), 0, 120) : null,
                'paid_at' => $paidAt,
                'received_by' => $receivedBy ?? auth()->id(),
            ]);

            $order ? self::rebalanceOrder($order) : self::rebalanceCustomer($customer->id);

            return $payment;
        });
    }

    /** Cobro for what's left of an order (nothing when it's already paid). */
    public static function payRemaining(Order $order, string $method, ?string $reference = null, ?int $receivedBy = null): ?Payment
    {
        $order->refresh();
        $remaining = $order->remaining();
        if (OrderTotals::cents($remaining) === 0) {
            return null;
        }

        return self::record(['order_id' => $order->id, 'amount' => $remaining, 'method' => $method, 'reference' => $reference], $receivedBy);
    }

    /** «Entregado y pagado»: delivers an open order and charges what's left of it. */
    public static function deliverAndPay(Order $order, string $method, ?string $reference = null, ?int $receivedBy = null): ?Payment
    {
        if (! array_key_exists($method, Payment::METHODS)) {
            throw ValidationException::withMessages(['method' => 'Elige efectivo o transferencia.']);
        }

        return DB::transaction(function () use ($order, $method, $reference, $receivedBy) {
            if ($order->isOpen()) {
                $order->markDelivered();
            }

            return self::payRemaining($order, $method, $reference, $receivedBy);
        });
    }

    /** Annuls a mistaken cobro (it stays, with who and why) and spreads the rest again. */
    public static function void(Payment $payment, string $reason, ?int $userId): void
    {
        if ($payment->isVoided()) {
            throw ValidationException::withMessages(['reason' => 'Este cobro ya está anulado.']);
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Escribe el motivo.']);
        }

        DB::transaction(function () use ($payment, $reason, $userId) {
            $payment->voided_at = now();
            $payment->voided_by = $userId;
            $payment->void_reason = mb_substr($reason, 0, 255);
            $payment->save();

            if ($payment->customer_id) {
                self::rebalanceCustomer($payment->customer_id);
            } elseif ($payment->order) {
                self::rebalanceOrder($payment->order);
            } else {
                $payment->allocations()->delete();
            }
        });
    }

    /**
     * «Editar cobro»: a cobro taken with the wrong amount (a partial payment of $40 that was
     * really $50), method, reference or date. Cobros are never changed in place: the old one is
     * annulled («Corregido: …», with who did it) and a new one is recorded for the same order or
     * account, received by the same partner. Returns the new cobro, or the same one when
     * nothing changed. $data: amount, method, reference, paid_at, note (optional, why).
     */
    public static function correct(Payment $payment, array $data, ?int $userId): Payment
    {
        $payment = Payment::with('order')->findOrFail($payment->id);
        if ($payment->isVoided()) {
            throw ValidationException::withMessages(['amount' => 'Este cobro está anulado: ya no se puede editar.']);
        }
        $order = $payment->order;
        if ($order && $order->status === 'cancelado' && ! $payment->customer_id) {
            throw ValidationException::withMessages(['amount' => "El pedido {$order->code} está cancelado y no tiene cliente: si devolviste el dinero, anula el cobro."]);
        }

        $amount = $data['amount'] ?? null;
        $method = $data['method'] ?? $payment->method;
        $reference = $method === 'transferencia' && filled($data['reference'] ?? null) ? mb_substr(trim($data['reference']), 0, 120) : null;
        $paidAt = filled($data['paid_at'] ?? null) ? Carbon::parse($data['paid_at']) : $payment->paid_at;
        // The form shows minutes only: the same minute keeps the cobro's own time
        if ($paidAt->format('Y-m-d H:i') === $payment->paid_at->format('Y-m-d H:i')) {
            $paidAt = $payment->paid_at;
        }

        $same = is_numeric($amount) && OrderTotals::same($amount, $payment->amount)
            && $method === $payment->method
            && $reference === $payment->reference
            && $paidAt->format('Y-m-d H:i') === $payment->paid_at->format('Y-m-d H:i');
        if ($same) {
            return $payment;
        }

        $changes = collect([
            is_numeric($amount) && ! OrderTotals::same($amount, $payment->amount)
                ? OrderTotals::format($payment->amount).' → '.OrderTotals::format(OrderTotals::money(OrderTotals::cents($amount)))
                : null,
            $method !== $payment->method ? (Payment::METHODS[$payment->method] ?? $payment->method).' → '.(Payment::METHODS[$method] ?? $method) : null,
            $reference !== $payment->reference && $method === $payment->method ? 'referencia' : null,
            $paidAt->format('Y-m-d H:i') !== $payment->paid_at->format('Y-m-d H:i') ? 'fecha' : null,
        ])->filter()->implode(', ');
        $note = trim((string) ($data['note'] ?? ''));
        $reason = 'Corregido: '.$changes.($note !== '' ? '. '.$note : '');

        return DB::transaction(function () use ($payment, $order, $amount, $method, $reference, $paidAt, $reason, $userId) {
            self::void($payment, $reason, $userId);

            $fields = [
                'amount' => $amount,
                'method' => $method,
                'reference' => $reference,
                'paid_at' => $paidAt,
            ];

            // A cobro on an order the customer later cancelled: the money is on their account
            if ($order && $order->status === 'cancelado') {
                $new = self::record($fields + ['customer_id' => $payment->customer_id], $payment->received_by ?? $userId);
                $new->forceFill(['order_id' => $order->id])->save();

                return $new;
            }

            return self::record($fields + ($order ? ['order_id' => $order->id] : ['customer_id' => $payment->customer_id]), $payment->received_by ?? $userId);
        });
    }

    /** Spreads again the cobros of the order's customer, or of the order itself for a counter sale. */
    public static function rebalanceOrder(Order $order): void
    {
        if ($order->customer_id) {
            self::rebalanceCustomer($order->customer_id);
        } else {
            $payments = Payment::valid()->where('order_id', $order->id)->whereNull('customer_id')
                ->orderBy('paid_at')->orderBy('id')->get();
            self::spread(collect([Order::find($order->id)])->filter(), $payments);
        }

        // Keep the caller's copy in step (orders.paid is written with a query, without events)
        $order->setRawAttributes(array_merge($order->getAttributes(), ['paid' => Order::whereKey($order->id)->value('paid')]), true);
    }

    public static function rebalanceCustomer(int $customerId): void
    {
        DB::transaction(function () use ($customerId) {
            $orders = Order::where('customer_id', $customerId)->orderBy('created_at')->orderBy('id')->get();
            $payments = Payment::valid()->where('customer_id', $customerId)->orderBy('paid_at')->orderBy('id')->get();

            $credit = self::spread($orders, $payments, Payment::where('customer_id', $customerId)->pluck('id'));

            // Balance: what's owed on delivered orders, minus money left in their favor
            $owed = 0;
            $since = null;
            foreach ($orders->where('status', 'entregado') as $order) {
                $left = OrderTotals::cents($order->total) - OrderTotals::cents($order->paid);
                if ($left > 0) {
                    $owed += $left;
                    $since = $since === null || $order->delivered_at?->lt($since) ? $order->delivered_at : $since;
                }
            }

            Customer::whereKey($customerId)->update([
                'balance' => OrderTotals::money($owed - $credit),
                'owing_since' => $owed > 0 ? $since : null,
            ]);
        });
    }

    /**
     * Writes the allocations of $payments over $orders and each order's paid.
     * Returns the centavos left over (money in the customer's favor).
     *
     * @param  Collection<int, Order>  $orders
     * @param  Collection<int, Payment>  $payments  valid ones, oldest first
     * @param  Collection<int, int>|null  $allPaymentIds  also clears allocations of annulled cobros
     */
    private static function spread(Collection $orders, Collection $payments, ?Collection $allPaymentIds = null): int
    {
        $due = [];
        foreach ($orders as $order) {
            $due[$order->id] = $order->status === 'cancelado' ? 0 : OrderTotals::cents($order->total);
        }
        // Delivered first, oldest first; then the ones still to deliver
        $priority = $orders->where('status', 'entregado')->merge($orders->whereIn('status', Order::OPEN))->pluck('id')->all();

        $left = [];
        $alloc = [];
        $give = function (int $paymentId, int $orderId) use (&$due, &$left, &$alloc) {
            $amount = min($left[$paymentId], $due[$orderId]);
            if ($amount > 0) {
                $alloc[] = [$paymentId, $orderId, $amount];
                $left[$paymentId] -= $amount;
                $due[$orderId] -= $amount;
            }
        };

        foreach ($payments as $payment) {
            $left[$payment->id] = OrderTotals::cents($payment->amount);
            if ($payment->order_id && isset($due[$payment->order_id])) {
                $give($payment->id, $payment->order_id);
            }
        }
        foreach ($payments as $payment) {
            foreach ($priority as $orderId) {
                if ($left[$payment->id] === 0) {
                    break;
                }
                $give($payment->id, $orderId);
            }
        }

        $paymentIds = ($allPaymentIds ?? collect())->merge($payments->pluck('id'))->unique()->values();
        PaymentAllocation::where(fn ($q) => $q->whereIn('payment_id', $paymentIds)->orWhereIn('order_id', $orders->pluck('id')))->delete();

        $now = now();
        $paid = array_fill_keys($orders->pluck('id')->all(), 0);
        $rows = [];
        foreach ($alloc as [$paymentId, $orderId, $amount]) {
            $rows[] = ['payment_id' => $paymentId, 'order_id' => $orderId, 'amount' => OrderTotals::money($amount), 'created_at' => $now, 'updated_at' => $now];
            $paid[$orderId] += $amount;
        }
        if ($rows !== []) {
            PaymentAllocation::insert($rows);
        }

        foreach ($orders as $order) {
            if (OrderTotals::cents($order->paid) !== $paid[$order->id]) {
                Order::whereKey($order->id)->update(['paid' => OrderTotals::money($paid[$order->id])]);
            }
            $order->setRawAttributes(array_merge($order->getAttributes(), ['paid' => OrderTotals::money($paid[$order->id])]), true);
        }

        return array_sum($left);
    }

    /**
     * What the customer would owe with everything still open: balance plus unpaid orders still
     * to deliver, plus $extra (an order being taken). Compared with the credit limit.
     */
    public static function exposure(Customer $customer, mixed $extra = 0): string
    {
        $open = Order::where('customer_id', $customer->id)->open()->get()
            ->sum(fn (Order $o) => OrderTotals::cents($o->remaining()));

        return OrderTotals::money(OrderTotals::cents($customer->balance) + $open + OrderTotals::cents($extra));
    }

    /** Warning text when the customer goes over their credit limit, null otherwise */
    public static function limitWarning(Customer $customer, mixed $extra = 0): ?string
    {
        if ($customer->credit_limit === null || OrderTotals::cents($customer->credit_limit) <= 0) {
            return null;
        }
        $exposure = self::exposure($customer, $extra);
        if (OrderTotals::cents($exposure) <= OrderTotals::cents($customer->credit_limit)) {
            return null;
        }

        return "{$customer->name} pasa su límite de fiado: lleva ".OrderTotals::format($exposure)
            .' sin pagar y su límite es '.OrderTotals::format($customer->credit_limit).'.';
    }

    /** Rebuilds every allocation, order paid and customer balance (arcana:recalcular-saldos). */
    public static function rebuildAll(): void
    {
        Customer::query()->pluck('id')->each(fn ($id) => self::rebalanceCustomer($id));
        Order::whereNull('customer_id')->get()->each(fn (Order $o) => self::rebalanceOrder($o));
    }
}
