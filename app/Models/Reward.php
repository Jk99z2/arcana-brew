<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cupón: a free coffee for a full card (period = card number) or a birthday coffee (period =
 * year). Written only by App\Support\Loyalty. Used once: order_item_id is the free line it
 * was redeemed on (unique). voided_at: its card lost a sello before it was used.
 * notified_at: a birthday coupon's aviso went out (App\Support\CardAlerts::birthdays()).
 */
class Reward extends Model
{
    public const TYPES = ['free_coffee' => 'Café gratis', 'birthday' => 'Café de cumpleaños'];

    protected $fillable = ['customer_id', 'type', 'period', 'expires_at'];

    protected function casts(): array
    {
        return [
            'period' => 'integer',
            'expires_at' => 'datetime',
            'redeemed_at' => 'datetime',
            'voided_at' => 'datetime',
            'notified_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function redeemer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'redeemed_by');
    }

    /** Can be used now: not used, not voided, not expired */
    public function scopeAvailable(Builder $query): void
    {
        $query->whereNull('redeemed_at')->whereNull('voided_at')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function isAvailable(): bool
    {
        return $this->redeemed_at === null && $this->voided_at === null
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function label(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    /** "Vence el 21 de febrero", "Sin vencimiento" */
    public function expiryLabel(): string
    {
        return $this->expires_at
            ? 'Vence el '.$this->expires_at->locale('es')->isoFormat('D [de] MMMM')
            : 'Sin vencimiento';
    }

    /** Disponible, Usado, Vencido or Anulado */
    public function statusLabel(): string
    {
        return match (true) {
            $this->redeemed_at !== null => 'Usado',
            $this->voided_at !== null => 'Anulado',
            $this->expires_at !== null && ! $this->expires_at->isFuture() => 'Vencido',
            default => 'Disponible',
        };
    }
}
