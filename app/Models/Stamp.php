<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Sello de la tarjeta de lealtad, earned by a delivered order, or added by hand by the staff
 * for a purchase that isn't an order in the app (order_id null, with purchased_on and a note).
 * Written only by App\Support\Loyalty. Never deleted: undone with voided_at, voided_by and a reason.
 */
class Stamp extends Model
{
    protected $fillable = ['customer_id', 'order_id', 'seq', 'purchased_on', 'note', 'created_by'];

    protected function casts(): array
    {
        return [
            'seq' => 'integer',
            'purchased_on' => 'date',
            'voided_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function isManual(): bool
    {
        return $this->order_id === null;
    }

    /** Sellos that count (not undone) */
    public function scopeLive(Builder $query): void
    {
        $query->whereNull('voided_at');
    }
}
