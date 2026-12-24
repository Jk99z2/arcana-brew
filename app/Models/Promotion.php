<?php

namespace App\Models;

use App\Support\OrderTotals;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Promoción: a discount the staff set up in the admin (Promociones). Without a code it applies
 * by itself when its days, dates and hours match; with a code it is a cupón and applies only
 * when someone enters the code. App\Support\Promotions works out what each order gets.
 */
class Promotion extends Model
{
    public const TYPES = [
        'percent' => 'Porcentaje de descuento',
        'fixed' => 'Monto de descuento por pedido',
        'price' => 'Precio especial',
        'bogo' => '2x1, 3x2… (lleva y paga)',
    ];

    public const CHANNELS = [
        'all' => 'En el panel y en pedidos en línea',
        'panel' => 'Solo en el panel (Pedidos)',
        'online' => 'Solo en pedidos en línea',
    ];

    /**
     * Who sees it in «Mi tarjeta» and can get its aviso (null: nobody, only the staff know it).
     * It doesn't change who can use it: a cupón works for whoever types the code.
     */
    public const AUDIENCES = [
        'card' => 'Todos los clientes con tarjeta',
        'partners' => 'Solo socios (con «Puede pedir en línea»)',
    ];

    /** Shown to customers next to each promotion in «Mi tarjeta» */
    public const CUSTOMER_CHANNELS = [
        'all' => 'En el mostrador y en tus pedidos en línea',
        'panel' => 'Solo en el mostrador',
        'online' => 'Solo en pedidos en línea',
    ];

    /** ISO weekday (1 = lunes) → name */
    public const DAYS = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];

    public const STATUSES = [
        'now' => 'Aplica ahora',
        'today' => 'Hoy, en otro horario',
        'scheduled' => 'Programada',
        'ended' => 'Terminó',
        'used_up' => 'Sin usos',
        'off' => 'Apagada',
    ];

    public const STATUS_COLORS = ['now' => 'success', 'today' => 'info', 'scheduled' => 'info', 'ended' => 'gray', 'used_up' => 'gray', 'off' => 'gray'];

    protected $fillable = [
        'name', 'type', 'value', 'buy_qty', 'pay_qty', 'all_items', 'code', 'days', 'starts_on', 'ends_on',
        'time_from', 'time_until', 'min_total', 'max_uses', 'channel', 'audience', 'active',
    ];

    protected $attributes = ['all_items' => true, 'channel' => 'all', 'active' => true];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'min_total' => 'decimal:2',
            'buy_qty' => 'integer',
            'pay_qty' => 'integer',
            'max_uses' => 'integer',
            'all_items' => 'boolean',
            'active' => 'boolean',
            'days' => 'array',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'announced_at' => 'datetime',
        ];
    }

    public function menuItems(): BelongsToMany
    {
        return $this->belongsToMany(MenuItem::class);
    }

    /** Times it was used, one row per order (orders.coupon_code aside) */
    public function orderPromotions(): HasMany
    {
        return $this->hasMany(OrderPromotion::class);
    }

    public function isCoupon(): bool
    {
        return filled($this->code);
    }

    /** Coupon codes are kept and compared in capitals, without spaces */
    public static function normalizeCode(?string $code): ?string
    {
        $code = mb_strtoupper(preg_replace('/\s+/', '', (string) $code));

        return $code === '' ? null : mb_substr($code, 0, 30);
    }

    protected function setCodeAttribute(?string $value): void
    {
        $this->attributes['code'] = self::normalizeCode($value);
    }

    /** Orders that used it and weren't cancelled (optionally leaving one out: the order being edited) */
    public function uses(?int $exceptOrderId = null): int
    {
        return $this->orderPromotions()
            ->whereHas('order', fn (Builder $q) => $q->where('status', '!=', 'cancelado')
                ->when($exceptOrderId, fn (Builder $q) => $q->whereKeyNot($exceptOrderId)))
            ->count();
    }

    public function usedUp(?int $exceptOrderId = null): bool
    {
        return $this->max_uses !== null && $this->uses($exceptOrderId) >= $this->max_uses;
    }

    public function appliesOn(string $channel): bool
    {
        return $this->channel === 'all' || $this->channel === $channel;
    }

    /** Active, and its days, dates and hours include this moment (app time zone) */
    public function runsAt(CarbonInterface $at): bool
    {
        return $this->active && $this->onDateOf($at) && $this->inHours($at);
    }

    /** Dates and weekday only, not the hours */
    public function onDateOf(CarbonInterface $at): bool
    {
        $at = Carbon::instance($at)->setTimezone(config('app.timezone'));
        $day = $at->toDateString();

        if ($this->starts_on && $day < $this->starts_on->toDateString()) {
            return false;
        }
        if ($this->ends_on && $day > $this->ends_on->toDateString()) {
            return false;
        }

        $days = array_map('intval', (array) $this->days);

        return $days === [] || in_array($at->isoWeekday(), $days, true);
    }

    public function inHours(CarbonInterface $at): bool
    {
        if (! $this->time_from && ! $this->time_until) {
            return true;
        }
        $time = Carbon::instance($at)->setTimezone(config('app.timezone'))->format('H:i:s');
        $from = $this->time_from ? self::clock($this->time_from) : '00:00:00';
        $until = $this->time_until ? self::clock($this->time_until) : '23:59:59';

        return $from <= $until
            ? $time >= $from && $time <= $until
            : $time >= $from || $time <= $until; // e.g. 22:00 to 02:00
    }

    /** now | today | scheduled | ended | used_up | off, for the list */
    public function status(?CarbonInterface $at = null): string
    {
        $at ??= now();
        $today = Carbon::instance($at)->setTimezone(config('app.timezone'))->toDateString();

        return match (true) {
            ! $this->active => 'off',
            $this->ends_on !== null && $today > $this->ends_on->toDateString() => 'ended',
            $this->usedUp() => 'used_up',
            $this->runsAt($at) => 'now',
            $this->onDateOf($at) => 'today',
            default => 'scheduled',
        };
    }

    /**
     * Shown in $customer's «Mi tarjeta»: marked for them (socios see both kinds) and not
     * finished: off, ended and used-up promotions are left out.
     */
    public function isShownTo(Customer $customer): bool
    {
        return $this->audience !== null
            && ($this->audience === 'card' || $customer->isPartner())
            && in_array($this->status(), ['now', 'today', 'scheduled'], true);
    }

    /** The promotions $customer sees in «Mi tarjeta», those that apply now first */
    public static function shownTo(Customer $customer): Collection
    {
        $order = ['now' => 0, 'today' => 1, 'scheduled' => 2];

        return self::with('menuItems')
            ->where('active', true)
            ->whereIn('audience', $customer->isPartner() ? ['card', 'partners'] : ['card'])
            ->orderBy('created_at', 'desc')
            ->get()
            ->filter(fn (self $promo) => $promo->isShownTo($customer))
            ->sortBy(fn (self $promo) => $order[$promo->status()] ?? 9)
            ->values();
    }

    /** "2x1", "10% de descuento", "$20 de descuento", "Precio especial $30" */
    public function summary(): string
    {
        return match ($this->type) {
            'percent' => rtrim(rtrim((string) $this->value, '0'), '.').'% de descuento',
            'fixed' => OrderTotals::format($this->value).' de descuento',
            'price' => 'Precio especial '.OrderTotals::format($this->value).' c/u',
            'bogo' => $this->buy_qty.'x'.$this->pay_qty,
            default => $this->type,
        };
    }

    /** "Todo el menú" or "Latte vainilla, Latte caramelo" */
    public function itemsLabel(): string
    {
        if ($this->all_items) {
            return 'Todo el menú';
        }
        $names = $this->menuItems->pluck('name');

        return $names->isEmpty() ? 'Ningún producto' : $names->implode(', ');
    }

    /** "Lunes y miércoles · del 1 al 31 de dic. · 8:00 a 11:00", or "Todos los días" */
    public function whenLabel(): string
    {
        $days = array_map('intval', (array) $this->days);
        sort($days);
        $parts = [];

        if ($days === [] || count($days) === 7) {
            $parts[] = 'Todos los días';
        } elseif ($days === [1, 2, 3, 4, 5]) {
            $parts[] = 'Lunes a viernes';
        } else {
            $names = array_map(fn ($d) => self::DAYS[$d] ?? (string) $d, $days);
            $last = array_pop($names);
            $parts[] = $names === [] ? $last : implode(', ', $names).' y '.mb_strtolower($last);
        }

        $date = fn (Carbon $d) => $d->locale('es')->isoFormat('D [de] MMM YYYY');
        if ($this->starts_on && $this->ends_on) {
            $parts[] = 'del '.$date($this->starts_on).' al '.$date($this->ends_on);
        } elseif ($this->starts_on) {
            $parts[] = 'desde el '.$date($this->starts_on);
        } elseif ($this->ends_on) {
            $parts[] = 'hasta el '.$date($this->ends_on);
        }

        if ($this->time_from || $this->time_until) {
            $parts[] = ($this->time_from ? substr(self::clock($this->time_from), 0, 5) : '00:00')
                .' a '.($this->time_until ? substr(self::clock($this->time_until), 0, 5) : '23:59');
        }

        return implode(' · ', $parts);
    }

    /** "8:00" / "08:00:00" / a Carbon → "08:00:00" */
    private static function clock(mixed $time): string
    {
        if ($time instanceof CarbonInterface) {
            return $time->format('H:i:s');
        }
        $parts = array_map('intval', explode(':', (string) $time)) + [0, 0, 0];

        return sprintf('%02d:%02d:%02d', $parts[0], $parts[1] ?? 0, $parts[2] ?? 0);
    }
}
