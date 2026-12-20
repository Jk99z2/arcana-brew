<?php

namespace App\Support;

use App\Models\Order;
use Illuminate\Support\Carbon;

/**
 * Short order codes like A-1220-7K: prefix (Sitio › Ventas), month and day, and two characters
 * that are easy to read out loud (no 0/O, 1/I/L). Unique across all orders.
 */
class OrderCode
{
    public const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public const PREFIX_RULE = '/^[A-Z0-9]{1,3}$/';

    public static function prefix(): string
    {
        $prefix = strtoupper((string) (app(CafeSettings::class)->formState()['order_code_prefix'] ?? 'A'));

        return preg_match(self::PREFIX_RULE, $prefix) ? $prefix : 'A';
    }

    public static function generate(?Carbon $date = null): string
    {
        $base = self::prefix().'-'.($date ?? now())->format('md').'-';

        // 2 characters give 961 codes a day; after a few clashes, use 3
        for ($attempt = 0; $attempt < 40; $attempt++) {
            $code = $base.self::random($attempt < 20 ? 2 : 3);
            if (! Order::where('code', $code)->exists()) {
                return $code;
            }
        }

        return $base.self::random(6);
    }

    private static function random(int $length): string
    {
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $out;
    }
}
