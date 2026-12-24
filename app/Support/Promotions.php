<?php

namespace App\Support;

use App\Models\Order;
use App\Models\OrderPromotion;
use App\Models\Promotion;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Works out the promociones an order gets. Rules (shown to the staff in Promociones):
 *
 * - Promotions without a code apply by themselves when they are on and their days, dates and
 *   hours include the order's time (the moment it was placed, also when it is edited later).
 *   A promotion with a code is a cupón: it applies only when the code is entered, one per order.
 * - Each drink (each unit) gets at most one promotion. When several could apply, the one that
 *   takes off the most goes first, then the next one on the drinks still left, and so on.
 * - Lines whose price was changed by hand (a thermo) or that cost $0 (a free coffee from the
 *   tarjeta de lealtad) get no promotion: they already have their price.
 * - 2x1 / 3x2: in each group of N drinks of the promotion's products, the cheapest are free.
 *   A fixed amount comes off once per order (no more than what its products cost).
 *
 * Pure calculation; OrderBook::save writes the result (line discounts, order_promotions).
 */
class Promotions
{
    /**
     * @param  iterable  $lines  each: key, menu_item_id (or null), qty, unit_price, list_price (or null)
     * @param  string  $channel  panel | online
     * @return array{subtotal: int, discount: int, lines: array<string|int, int>, applied: list<array{promotion: Promotion, cents: int}>, coupon: ?string, coupon_error: ?string}
     *               money in centavos; lines = discount per line key
     */
    public static function calculate(iterable $lines, ?string $coupon, CarbonInterface $at, string $channel, ?int $orderId = null): array
    {
        $units = [];
        $subtotal = 0;
        $keys = [];
        foreach ($lines as $line) {
            $qty = max(0, (int) $line['qty']);
            $price = OrderTotals::cents($line['unit_price'] ?? 0);
            $subtotal += $qty * $price;
            $keys[] = $line['key'];

            $edited = isset($line['list_price']) && $line['list_price'] !== null && ! OrderTotals::same($line['list_price'], $line['unit_price']);
            if ($price <= 0 || $edited || empty($line['menu_item_id'])) {
                continue;
            }
            for ($i = 0; $i < $qty; $i++) {
                $units[] = ['line' => $line['key'], 'menu' => (int) $line['menu_item_id'], 'cents' => $price];
            }
        }

        $result = [
            'subtotal' => $subtotal,
            'discount' => 0,
            'lines' => array_fill_keys($keys, 0),
            'applied' => [],
            'coupon' => Promotion::normalizeCode($coupon),
            'coupon_error' => null,
        ];

        $candidates = Promotion::with('menuItems')->whereNull('code')->where('active', true)->get()
            ->filter(fn (Promotion $p) => self::usable($p, $at, $channel, $subtotal, $orderId) === null)
            ->values();

        $couponPromotion = null;
        if ($result['coupon'] !== null) {
            $couponPromotion = Promotion::with('menuItems')->where('code', $result['coupon'])->first();
            $error = $couponPromotion
                ? self::usable($couponPromotion, $at, $channel, $subtotal, $orderId)
                : 'No existe el cupón '.$result['coupon'].'.';
            if ($error !== null) {
                $result['coupon_error'] = str_replace(':code', $result['coupon'], $error);
                $couponPromotion = null;
            } else {
                $candidates->push($couponPromotion);
            }
        }

        // Greedy: the promotion that saves the most on the drinks still free of a promotion
        $available = array_fill_keys(array_keys($units), true);
        $perUnit = array_fill(0, count($units), 0);
        while ($candidates->isNotEmpty() && $available !== []) {
            $best = null;
            foreach ($candidates as $index => $promotion) {
                $evaluation = self::evaluate($promotion, $units, $available);
                if ($evaluation['saving'] > 0 && ($best === null || $evaluation['saving'] > $best['saving']
                    || ($evaluation['saving'] === $best['saving'] && $promotion->id < $best['promotion']->id))) {
                    $best = $evaluation + ['promotion' => $promotion, 'index' => $index];
                }
            }
            if ($best === null) {
                break;
            }
            foreach ($best['discounts'] as $u => $cents) {
                $perUnit[$u] += $cents;
            }
            foreach ($best['used'] as $u) {
                unset($available[$u]);
            }
            $result['applied'][] = ['promotion' => $best['promotion'], 'cents' => $best['saving']];
            $candidates->forget($best['index']);
        }

        foreach ($units as $u => $unit) {
            $result['lines'][$unit['line']] += $perUnit[$u];
        }
        $result['discount'] = array_sum($perUnit);

        if ($couponPromotion && ! collect($result['applied'])->contains(fn ($a) => $a['promotion']->is($couponPromotion))) {
            $result['coupon_error'] = 'El cupón '.$result['coupon'].' no aplica a estos productos'
                .($couponPromotion->all_items ? '' : ' (es para '.$couponPromotion->itemsLabel().')')
                .(collect($result['applied'])->isNotEmpty() ? ' o ya tienen una promoción mejor' : '').'.';
        }

        return $result;
    }

    /** Null when the promotion can apply to this order, else why not (":code" = its code) */
    public static function usable(Promotion $promotion, CarbonInterface $at, string $channel, int $subtotal, ?int $orderId): ?string
    {
        $coupon = $promotion->isCoupon();
        $name = $coupon ? 'El cupón :code' : 'La promoción '.$promotion->name;

        return match (true) {
            ! $promotion->active => $name.($coupon ? ' está apagado.' : ' está apagada.'),
            ! $promotion->appliesOn($channel) => $name.($channel === 'online' ? ' no es para pedidos en línea.' : ' solo es para pedidos en línea.'),
            ! $promotion->onDateOf($at) || ! $promotion->inHours($at) => $name.' no aplica en este momento. '.($coupon ? 'Es válido: ' : 'Es válida: ').mb_strtolower($promotion->whenLabel()).'.',
            $promotion->min_total !== null && $subtotal < OrderTotals::cents($promotion->min_total) => $name.' es para pedidos desde '.OrderTotals::format($promotion->min_total).'.',
            $promotion->usedUp($orderId) => $name.' ya se usó todas las veces que permite.',
            default => null,
        };
    }

    /**
     * What one promotion takes off the units still available.
     *
     * @return array{saving: int, discounts: array<int, int>, used: list<int>}
     */
    private static function evaluate(Promotion $promotion, array $units, array $available): array
    {
        $ids = $promotion->all_items ? null : $promotion->menuItems->pluck('id')->map(fn ($id) => (int) $id)->all();
        $eligible = [];
        foreach (array_keys($available) as $u) {
            if ($ids === null || in_array($units[$u]['menu'], $ids, true)) {
                $eligible[] = $u;
            }
        }
        $none = ['saving' => 0, 'discounts' => [], 'used' => []];
        if ($eligible === []) {
            return $none;
        }
        $total = array_sum(array_map(fn ($u) => $units[$u]['cents'], $eligible));
        $value = OrderTotals::cents($promotion->value);

        switch ($promotion->type) {
            case 'percent':
                $percent = min(100, max(0, (float) $promotion->value));
                $saving = (int) round($total * $percent / 100);

                return ['saving' => $saving, 'discounts' => self::spread($saving, $eligible, $units), 'used' => $eligible];

            case 'fixed':
                $saving = min($value, $total);

                return ['saving' => $saving, 'discounts' => self::spread($saving, $eligible, $units), 'used' => $eligible];

            case 'price':
                $discounts = [];
                foreach ($eligible as $u) {
                    if ($units[$u]['cents'] > $value) {
                        $discounts[$u] = $units[$u]['cents'] - $value;
                    }
                }

                return ['saving' => array_sum($discounts), 'discounts' => $discounts, 'used' => array_keys($discounts)];

            case 'bogo':
                $buy = (int) $promotion->buy_qty;
                $free = $buy - (int) $promotion->pay_qty;
                if ($buy < 2 || $free < 1) {
                    return $none;
                }
                // Most expensive first; in each full group the last (cheapest) ones are free
                usort($eligible, fn ($a, $b) => [$units[$b]['cents'], $a] <=> [$units[$a]['cents'], $b]);
                $discounts = [];
                $used = [];
                foreach (array_chunk($eligible, $buy) as $group) {
                    if (count($group) < $buy) {
                        break;
                    }
                    foreach (array_slice($group, $buy - $free) as $u) {
                        $discounts[$u] = $units[$u]['cents'];
                    }
                    array_push($used, ...$group);
                }

                return ['saving' => array_sum($discounts), 'discounts' => $discounts, 'used' => $used];
        }

        return $none;
    }

    /** Splits an amount over units in proportion to their price, to the centavo */
    private static function spread(int $amount, array $eligible, array $units): array
    {
        $total = array_sum(array_map(fn ($u) => $units[$u]['cents'], $eligible));
        if ($amount <= 0 || $total <= 0) {
            return [];
        }
        $shares = [];
        $remainders = [];
        foreach ($eligible as $u) {
            $exact = $amount * $units[$u]['cents'] / $total;
            $shares[$u] = (int) floor($exact);
            $remainders[$u] = $exact - $shares[$u];
        }
        $left = $amount - array_sum($shares);
        arsort($remainders);
        foreach (array_keys($remainders) as $u) {
            if ($left <= 0) {
                break;
            }
            $shares[$u]++;
            $left--;
        }

        return $shares;
    }

    /** Lines of a saved order, as calculate() takes them */
    public static function orderLines(Order $order): Collection
    {
        return $order->items()->with('variant')->get()->map(fn ($item) => [
            'key' => $item->id,
            'menu_item_id' => $item->variant?->menu_item_id,
            'qty' => $item->qty,
            'unit_price' => $item->unit_price,
            'list_price' => $item->list_price,
        ]);
    }

    /**
     * Applies the promotions to a saved order (inside OrderBook's transaction): line discounts,
     * the order's discount and its order_promotions. A cupón that can't apply stops the save.
     */
    public static function applyTo(Order $order): void
    {
        $order->load('items');
        $result = $order->promos_off
            ? ['discount' => 0, 'lines' => [], 'applied' => [], 'coupon_error' => null]
            : self::calculate(
                self::orderLines($order),
                $order->coupon_code,
                $order->created_at ?? now(),
                $order->source === 'web' ? 'online' : 'panel',
                $order->id,
            );

        if ($result['coupon_error'] !== null) {
            throw ValidationException::withMessages(['coupon' => $result['coupon_error']]);
        }

        foreach ($order->items as $item) {
            $item->discount = OrderTotals::money($result['lines'][$item->id] ?? 0);
            if ($item->isDirty('discount')) {
                $item->save();
            }
        }

        $order->promotions()->delete();
        foreach ($result['applied'] as $applied) {
            OrderPromotion::create([
                'order_id' => $order->id,
                'promotion_id' => $applied['promotion']->id,
                'name' => $applied['promotion']->name,
                'code' => $applied['promotion']->code,
                'amount' => OrderTotals::money($applied['cents']),
            ]);
        }
        $order->discount = OrderTotals::money($result['discount']);
    }
}
