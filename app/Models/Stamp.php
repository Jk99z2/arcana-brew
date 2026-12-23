<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Sello de la tarjeta de lealtad, earned by a delivered order. Written only by
 * App\Support\Loyalty. Never deleted: undone with voided_at, voided_by and a reason.
 */
class Stamp extends Model
{
    protected $fillable = ['customer_id', 'order_id', 'seq', 'created_by'];

    protected function casts(): array
    {
        return [
            'seq' => 'integer',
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

    /** Sellos that count (not undone) */
    public function scopeLive(Builder $query): void
    {
        $query->whereNull('voided_at');
    }
}
