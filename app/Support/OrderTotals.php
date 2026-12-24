<?php

namespace App\Support;

use App\Models\Order;

/**
 * The one place that adds up money for orders (admin, tests and, later, reports), in whole
 * centavos so sums never drift: decimal(10,2) in, decimal strings out.
 */
class OrderTotals
{
    /** "45.50" / 45.5 / "45" → 4550 */
    public static function cents(mixed $amount): int
    {
        if ($amount === null || $amount === '') {
            return 0;
        }

        return (int) round(((float) $amount) * 100);
    }

    /** 4550 → "45.50" */
    public static function money(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $cents = abs($cents);

        return $sign.intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    /** qty × unit price, less the line's promotion discount, as a decimal string */
    public static function line(int $qty, mixed $unitPrice, mixed $discount = 0): string
    {
        return self::money(max(0, $qty * self::cents($unitPrice) - self::cents($discount)));
    }

    /** Sum of lines given as ['qty' => .., 'unit_price' => .., 'discount' => .. (optional)] */
    public static function total(iterable $lines): string
    {
        $sum = 0;
        foreach ($lines as $line) {
            $sum += max(0, (int) $line['qty'] * self::cents($line['unit_price']) - self::cents($line['discount'] ?? 0));
        }

        return self::money($sum);
    }

    /** Cost of the lines (unit_cost × qty); lines without a cost count as 0. */
    public static function cost(iterable $lines): string
    {
        $sum = 0;
        foreach ($lines as $line) {
            $sum += (int) $line['qty'] * self::cents($line['unit_cost'] ?? null);
        }

        return self::money($sum);
    }

    public static function same(mixed $a, mixed $b): bool
    {
        return self::cents($a) === self::cents($b);
    }

    /** "$1,234.50" or "$45" (no centavos when there are none), as on the menu */
    public static function format(mixed $amount): string
    {
        $cents = self::cents($amount);
        $decimals = $cents % 100 === 0 ? 0 : 2;

        return ($cents < 0 ? '-$' : '$').number_format(abs($cents) / 100, $decimals);
    }

    /** Recompute every line_total and the order total from the stored lines (net of promotions). */
    public static function refresh(Order $order): void
    {
        $order->load('items');
        foreach ($order->items as $item) {
            $item->line_total = self::line($item->qty, $item->unit_price, $item->discount);
            if ($item->isDirty('line_total')) {
                $item->save();
            }
        }
        $order->total = self::total($order->items->map->only(['qty', 'unit_price', 'discount']));
        $order->save();
    }
}
