<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A promotion an order got, with a copy of its name and code and what it took off, so the
 * order still says it after the promotion changes or is deleted. Written only by OrderBook.
 */
class OrderPromotion extends Model
{
    protected $fillable = ['order_id', 'promotion_id', 'name', 'code', 'amount'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    /** "2x1 en lattes" or "Cupón AMIGO10" */
    public function label(): string
    {
        return $this->name.($this->code && ! str_contains(mb_strtoupper($this->name), $this->code) ? ' (cupón '.$this->code.')' : '');
    }
}
