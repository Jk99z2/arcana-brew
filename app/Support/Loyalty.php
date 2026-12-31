<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\LoyaltyLog;
use App\Models\MenuItemVariant;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Reward;
use App\Models\Stamp;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Tarjeta de lealtad. The only writer of stamps, rewards and loyalty_log.
 *
 * - A delivered order with a customer earns sellos: 1 per order («purchase», the default) or
 *   1 per paid drink («drink»), config cafe.loyalty.stamp_mode. A line paid with a coupon
 *   earns nothing, so an order that is only a free coffee earns no sello.
 * - Progress is counted from the live sello rows, never stored. Every stamps_needed (10) live
 *   sellos make one free coffee coupon (period = card number 1, 2, 3…); extra sellos carry over.
 * - Undoing a sello (or cancelling a delivered order) can take a card below its 10: its coupon
 *   is voided if unused; if already used, the next card simply needs that sello back.
 * - A coupon is redeemed into a delivered order with one free line (order_items.id kept in
 *   rewards.order_item_id, unique). Undoing the canje cancels that order.
 * - Purchases from before the tarjeta: the staff stamp a customer's delivered orders that have
 *   no sello yet (stampPastOrders, same unique key), or add sellos by hand for purchases that
 *   aren't orders in the app (addManualStamps: order_id null, with the day and a note).
 * - Avisos: a recorded purchase and a free coffee ready reach the customer's phone
 *   (App\Support\CardAlerts), once per order or per batch of past purchases.
 * - Birthday coupon: once a year, on the birthday (Feb 29 → Feb 28 in other years), only for
 *   customers with at least one delivered order (birthdayCoupons(), daily schedule).
 */
class Loyalty
{
    /** Most sellos added by hand at once */
    public const MAX_MANUAL = 50;

    public static function stampsNeeded(): int
    {
        return max(1, (int) config('cafe.loyalty.stamps_needed', 10));
    }

    /** purchase | drink */
    public static function mode(): string
    {
        return config('cafe.loyalty.stamp_mode') === 'drink' ? 'drink' : 'purchase';
    }

    /** Most a free coffee covers, or null for any drink */
    public static function freeCoffeeMax(): ?string
    {
        $max = config('cafe.loyalty.free_coffee_max');

        return is_numeric($max) && $max > 0 ? OrderTotals::money(OrderTotals::cents($max)) : null;
    }

    /**
     * @return array{stamps: int, on_card: int, needed: int, cards: int, owed: int}
     *               stamps = live sellos, on_card = on the current card, cards = free coffees
     *               earned, owed = sellos to win back after an undo of an already used card
     */
    public static function progress(Customer $customer): array
    {
        return self::progressFromCounts(
            $customer->stamps()->live()->count(),
            $customer->rewards()->where('type', 'free_coffee')->whereNull('voided_at')->count(),
        );
    }

    /** progress() from counts already loaded (Customer::scopeWithLoyalty), for lists */
    public static function progressFromCounts(int $stamps, int $cards): array
    {
        $needed = self::stampsNeeded();
        $onCard = $stamps - $needed * $cards;

        return [
            'stamps' => $stamps,
            'on_card' => max(0, $onCard),
            'needed' => $needed,
            'cards' => $cards,
            'owed' => max(0, -$onCard),
        ];
    }

    /** Sellos this order earns: paid lines only (a line paid with a coupon earns none) */
    public static function stampsFor(Order $order): int
    {
        $items = $order->items()->get();
        $rewarded = Reward::whereIn('order_item_id', $items->pluck('id'))->pluck('order_item_id')->all();
        $paid = $items->reject(fn (OrderItem $item) => in_array($item->id, $rewarded, true));

        if (self::mode() === 'drink') {
            return (int) $paid->sum('qty');
        }

        return $paid->isNotEmpty() ? 1 : 0;
    }

    /** Called by Order::saved: delivered → sellos; cancelled → sellos undone and canjes released */
    public static function orderSaved(Order $order): void
    {
        if (! $order->wasRecentlyCreated && ! $order->wasChanged('status')) {
            return;
        }

        if ($order->status === 'entregado' && $order->customer_id) {
            [$count, $issued] = self::stamp($order);
            CardAlerts::purchase($order, $count, $issued);
        } elseif ($order->status === 'cancelado') {
            $reason = 'Pedido '.$order->code.' cancelado'.(filled($order->cancel_reason) ? ': '.$order->cancel_reason : '');
            self::voidOrder($order, $order->cancelled_by, mb_substr($reason, 0, 255));
        }
    }

    /**
     * A delivered order was edited (OrderBook): its sellos follow the change. $before is what
     * stampsFor() gave before the edit and $customerBefore its customer then. A customer added
     * to a counter sale gets the order's sellos; in «drink» mode more or fewer drinks add or undo
     * that many sellos; an order left with no paid line loses its sello. Only the difference is
     * applied, so a sello undone by hand stays undone. No aviso to the customer.
     */
    public static function orderEdited(Order $order, int $before, ?int $customerBefore, ?int $userId = null): void
    {
        $order = Order::find($order->id);
        if (! $order || $order->status !== 'entregado' || ! $order->customer_id) {
            return;
        }
        $userId ??= auth('web')->id();

        if ((int) $customerBefore !== (int) $order->customer_id) {
            self::stamp($order, $userId);

            return;
        }

        $delta = self::stampsFor($order) - $before;
        if ($delta === 0) {
            return;
        }

        DB::transaction(function () use ($order, $userId, $delta) {
            $customer = Customer::whereKey($order->customer_id)->lockForUpdate()->first();
            if (! $customer) {
                return;
            }
            $all = Stamp::where('order_id', $order->id)->lockForUpdate()->orderBy('seq')->get();

            if ($delta < 0) {
                $reason = 'Pedido '.$order->code.' editado: '.(self::stampsFor($order) === 0 ? 'ya no tiene bebidas pagadas' : 'tiene menos bebidas');
                foreach ($all->whereNull('voided_at')->sortByDesc('seq')->take(-$delta) as $stamp) {
                    self::markStampVoided($stamp, $userId, $reason);
                }
            } else {
                $seq = (int) $all->max('seq');
                for ($i = 0; $i < $delta; $i++) {
                    Stamp::create([
                        'customer_id' => $customer->id,
                        'order_id' => $order->id,
                        'seq' => ++$seq,
                        'purchased_on' => ($order->delivered_at ?? now())->toDateString(),
                        'created_by' => $userId ?? $order->created_by,
                    ]);
                }
            }
            self::syncCoupons($customer, $userId);
        });
    }

    /**
     * Gives a delivered order its sellos (once: unique order_id + seq) and issues any coupon
     * they complete. Returns the number of sellos added.
     */
    public static function stampOrder(Order $order, ?int $userId = null): int
    {
        return self::stamp($order, $userId)[0];
    }

    /**
     * stampOrder() that also returns the coupons it issued, for the customer's aviso
     *
     * @return array{0: int, 1: Collection}
     */
    private static function stamp(Order $order, ?int $userId = null): array
    {
        if ($order->status !== 'entregado' || ! $order->customer_id) {
            return [0, collect()];
        }

        try {
            return DB::transaction(function () use ($order, $userId) {
                $customer = Customer::whereKey($order->customer_id)->lockForUpdate()->first();
                if (! $customer || Stamp::where('order_id', $order->id)->exists()) {
                    return [0, collect()];
                }

                $count = self::stampsFor($order);
                for ($seq = 1; $seq <= $count; $seq++) {
                    Stamp::create([
                        'customer_id' => $customer->id,
                        'order_id' => $order->id,
                        'seq' => $seq,
                        'purchased_on' => ($order->delivered_at ?? now())->toDateString(),
                        'created_by' => $userId ?? auth('web')->id() ?? $order->created_by,
                    ]);
                }
                $issued = $count > 0 ? self::syncCoupons($customer, $userId) : collect();

                return [$count, $issued];
            });
        } catch (UniqueConstraintViolationException) {
            return [0, collect()]; // stamped at the same moment by another request
        }
    }

    /** The customer's delivered orders that never got a sello (before 1.15.0, or added later), oldest first */
    public static function unstampedOrders(Customer $customer): Collection
    {
        return $customer->orders()
            ->where('status', 'entregado')
            ->whereDoesntHave('stamps')
            ->with('items')
            ->orderBy('delivered_at')
            ->get()
            ->filter(fn (Order $order) => self::stampsFor($order) > 0)
            ->values();
    }

    /** Stamps the chosen past orders of this customer. Returns the number of sellos added. */
    public static function stampPastOrders(Customer $customer, array $orderIds, ?int $userId): int
    {
        $orders = $customer->orders()->where('status', 'entregado')->whereIn('id', $orderIds)->orderBy('delivered_at')->get();
        if ($orders->isEmpty()) {
            throw ValidationException::withMessages(['orders' => 'Elige al menos un pedido entregado.']);
        }

        $added = 0;
        $stamped = [];
        $issued = collect();
        foreach ($orders as $order) {
            [$count, $coupons] = self::stamp($order, $userId);
            if ($count > 0) {
                $added += $count;
                $stamped[] = $order->code;
                $issued = $issued->merge($coupons);
            }
        }
        if ($added > 0) {
            self::log($customer->id, $userId, 'past_orders_stamped', [
                'details' => mb_substr(($added === 1 ? '1 sello' : "$added sellos").': '.implode(', ', $stamped), 0, 255),
            ]);
            // One aviso for the whole batch, never one per order
            CardAlerts::stampsAdded($customer, $added, $issued);
        }

        return $added;
    }

    /**
     * Sellos by hand for purchases that aren't orders in the app (before the app, a paper
     * note…). $count sellos dated $purchasedOn, with a note. They count like any other sello
     * and are undone the same way.
     */
    public static function addManualStamps(Customer $customer, mixed $count, mixed $purchasedOn, ?string $note, ?int $userId): int
    {
        $count = filter_var($count, FILTER_VALIDATE_INT);
        if ($count === false || $count < 1 || $count > self::MAX_MANUAL) {
            throw ValidationException::withMessages(['count' => 'Escribe de 1 a '.self::MAX_MANUAL.' sellos.']);
        }
        $day = filled($purchasedOn) ? Carbon::parse($purchasedOn)->startOfDay() : now()->startOfDay();
        if ($day->greaterThan(now())) {
            throw ValidationException::withMessages(['purchased_on' => 'La fecha de la compra no puede ser futura.']);
        }
        $note = filled($note) ? mb_substr(trim($note), 0, 255) : null;

        DB::transaction(function () use ($customer, $count, $day, $note, $userId) {
            $customer = Customer::whereKey($customer->id)->lockForUpdate()->firstOrFail();
            for ($seq = 1; $seq <= $count; $seq++) {
                Stamp::create([
                    'customer_id' => $customer->id,
                    'order_id' => null,
                    'seq' => $seq,
                    'purchased_on' => $day->toDateString(),
                    'note' => $note,
                    'created_by' => $userId,
                ]);
            }
            self::log($customer->id, $userId, 'manual_stamps', [
                'details' => mb_substr(($count === 1 ? '1 sello' : "$count sellos").' del '.$day->locale('es')->isoFormat('D [de] MMMM [de] YYYY').($note ? ': '.$note : ''), 0, 255),
            ]);
            $issued = self::syncCoupons($customer, $userId);
            CardAlerts::stampsAdded($customer, $count, $issued);
        });

        return $count;
    }

    /** Undoes one sello. The coupon of a card that is no longer full is voided if unused. */
    public static function voidStamp(Stamp $stamp, ?int $userId, string $reason): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Escribe por qué se deshace el sello.']);
        }

        DB::transaction(function () use ($stamp, $userId, $reason) {
            $customer = Customer::whereKey($stamp->customer_id)->lockForUpdate()->firstOrFail();
            $stamp = Stamp::whereKey($stamp->id)->lockForUpdate()->firstOrFail();
            if ($stamp->voided_at !== null) {
                throw ValidationException::withMessages(['reason' => 'Ese sello ya se había deshecho.']);
            }
            self::markStampVoided($stamp, $userId, $reason);
            self::syncCoupons($customer, $userId);
        });
    }

    /** Order cancelled: its sellos are undone and any coupon used on it is available again */
    public static function voidOrder(Order $order, ?int $userId, string $reason): void
    {
        DB::transaction(function () use ($order, $userId, $reason) {
            $stamps = Stamp::where('order_id', $order->id)->whereNull('voided_at')->lockForUpdate()->get();
            foreach ($stamps as $stamp) {
                self::markStampVoided($stamp, $userId, $reason);
            }

            $rewards = Reward::whereIn('order_item_id', $order->items()->pluck('id'))->lockForUpdate()->get();
            foreach ($rewards as $reward) {
                self::release($reward, $userId, $reason);
            }

            if ($stamps->isNotEmpty() && ($customer = Customer::whereKey($stamps->first()->customer_id)->lockForUpdate()->first())) {
                self::syncCoupons($customer, $userId);
            }
        });
    }

    /**
     * Issues a free coffee for every full card (reviving a voided one) and voids the unused
     * coupons of cards that are no longer full. Returns the coupons issued or revived.
     */
    public static function syncCoupons(Customer $customer, ?int $userId = null): Collection
    {
        $needed = self::stampsNeeded();
        $full = intdiv($customer->stamps()->live()->count(), $needed);
        $issued = collect();

        $existing = $customer->rewards()->where('type', 'free_coffee')->get()->keyBy('period');
        for ($card = 1; $card <= $full; $card++) {
            $reward = $existing->get($card);
            if (! $reward) {
                $reward = Reward::create([
                    'customer_id' => $customer->id,
                    'type' => 'free_coffee',
                    'period' => $card,
                    'expires_at' => self::freeCoffeeExpiry(),
                ]);
                $issued->push($reward);
            } elseif ($reward->voided_at !== null) {
                $reward->forceFill(['voided_at' => null, 'void_reason' => null, 'expires_at' => self::freeCoffeeExpiry()])->save();
                $issued->push($reward);
            }
        }

        foreach ($existing as $card => $reward) {
            if ($card > $full && $reward->voided_at === null && $reward->redeemed_at === null) {
                $reward->forceFill(['voided_at' => now(), 'void_reason' => 'Se deshizo un sello de esa tarjeta'])->save();
                self::log($customer->id, $userId, 'reward_voided', ['reward_id' => $reward->id, 'details' => 'Tarjeta '.$card.' sin sus '.$needed.' sellos']);
            }
        }

        return $issued;
    }

    /**
     * Canjea a coupon: a delivered order for the customer with one line of the chosen drink,
     * free (or charged what passes cafe.loyalty.free_coffee_max). The line earns no sello.
     */
    public static function redeem(Reward $reward, int $variantId, ?int $userId): Order
    {
        return DB::transaction(function () use ($reward, $variantId, $userId) {
            $reward = Reward::whereKey($reward->id)->lockForUpdate()->firstOrFail();
            if ($reward->redeemed_at !== null) {
                throw ValidationException::withMessages(['reward' => 'Este cupón ya se usó.']);
            }
            if ($reward->voided_at !== null) {
                throw ValidationException::withMessages(['reward' => 'Este cupón está anulado.']);
            }
            if ($reward->expires_at !== null && ! $reward->expires_at->isFuture()) {
                throw ValidationException::withMessages(['reward' => 'Este cupón ya venció.']);
            }

            $variant = MenuItemVariant::with('menuItem')->find($variantId);
            if (! $variant) {
                throw ValidationException::withMessages(['variant_id' => 'Elige la bebida.']);
            }
            $price = 0;
            if (($max = self::freeCoffeeMax()) !== null) {
                $price = max(0, OrderTotals::cents($variant->price) - OrderTotals::cents($max));
            }

            $order = OrderBook::save([
                'customer_id' => $reward->customer_id,
                'source' => 'panel',
                'notes' => 'Canje: '.$reward->label(),
                'promos_off' => true, // a free coffee gets no promoción on top
            ], [['variant_id' => $variant->id, 'qty' => 1, 'unit_price' => OrderTotals::money($price)]]);
            $item = $order->items->first();

            // Linked before delivery, so the free line earns no sello
            $updated = Reward::whereKey($reward->id)->whereNull('redeemed_at')->update([
                'redeemed_at' => now(),
                'redeemed_by' => $userId,
                'order_item_id' => $item->id,
                'updated_at' => now(),
            ]);
            if ($updated !== 1) {
                throw ValidationException::withMessages(['reward' => 'Este cupón ya se usó.']);
            }
            $order->markDelivered();

            self::log($reward->customer_id, $userId, 'reward_redeemed', [
                'reward_id' => $reward->id,
                'order_id' => $order->id,
                'details' => $reward->label().': '.$item->summary(),
            ]);

            return $order->fresh('items');
        });
    }

    /** Undoes a canje: the coupon is available again (if not expired) and its order is cancelled */
    public static function undoRedemption(Reward $reward, ?int $userId, string $reason): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Escribe por qué se deshace el canje.']);
        }

        DB::transaction(function () use ($reward, $userId, $reason) {
            $reward = Reward::whereKey($reward->id)->lockForUpdate()->firstOrFail();
            if ($reward->redeemed_at === null) {
                throw ValidationException::withMessages(['reason' => 'Ese cupón no está canjeado.']);
            }
            $order = $reward->orderItem?->order;
            self::release($reward, $userId, $reason);

            if ($order && $order->status !== 'cancelado') {
                $order->cancel('Canje deshecho: '.$reason, $userId);
            }
        });
    }

    /**
     * Birthday coupons for $day (default today, app time zone). Feb 29 birthdays get theirs on
     * Feb 28 when the year has no 29th. Returns the number issued.
     */
    public static function birthdayCoupons(?Carbon $day = null): int
    {
        $day = ($day ?? now())->copy()->startOfDay();
        $dates = [[$day->month, $day->day]];
        if ($day->month === 2 && $day->day === 28 && ! $day->isLeapYear()) {
            $dates[] = [2, 29];
        }

        $customers = Customer::query()
            ->where(function ($q) use ($dates) {
                foreach ($dates as [$month, $date]) {
                    $q->orWhere(fn ($q) => $q->where('birth_month', $month)->where('birth_day', $date));
                }
            })
            ->whereHas('orders', fn ($q) => $q->where('status', 'entregado'))
            ->get();

        $days = max(1, (int) config('cafe.loyalty.birthday_days', 7));
        $count = 0;
        foreach ($customers as $customer) {
            if (Reward::where(['customer_id' => $customer->id, 'type' => 'birthday', 'period' => $day->year])->exists()) {
                continue;
            }
            try {
                Reward::create([
                    'customer_id' => $customer->id,
                    'type' => 'birthday',
                    'period' => $day->year,
                    'expires_at' => $day->copy()->addDays($days - 1)->endOfDay(),
                ]);
                $count++;
            } catch (UniqueConstraintViolationException) {
                // issued by another run
            }
        }

        return $count;
    }

    public static function log(int $customerId, ?int $userId, string $action, array $extra = []): LoyaltyLog
    {
        return LoyaltyLog::create(['customer_id' => $customerId, 'user_id' => $userId, 'action' => $action] + $extra);
    }

    private static function markStampVoided(Stamp $stamp, ?int $userId, string $reason): void
    {
        $stamp->forceFill([
            'voided_at' => now(),
            'voided_by' => $userId,
            'void_reason' => mb_substr($reason, 0, 255),
        ])->save();

        self::log($stamp->customer_id, $userId, 'stamp_voided', [
            'stamp_id' => $stamp->id,
            'order_id' => $stamp->order_id,
            'details' => mb_substr($reason, 0, 255),
        ]);
    }

    private static function release(Reward $reward, ?int $userId, string $reason): void
    {
        if ($reward->redeemed_at === null) {
            return;
        }
        $orderId = $reward->orderItem?->order_id;
        $reward->forceFill(['redeemed_at' => null, 'redeemed_by' => null, 'order_item_id' => null])->save();

        self::log($reward->customer_id, $userId, 'redemption_undone', [
            'reward_id' => $reward->id,
            'order_id' => $orderId,
            'details' => mb_substr($reason, 0, 255),
        ]);
    }

    private static function freeCoffeeExpiry(): ?Carbon
    {
        $days = config('cafe.loyalty.free_coffee_days');

        return is_numeric($days) && $days > 0 ? now()->addDays((int) $days)->endOfDay() : null;
    }
}
