<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Cobro: money received for an order or as an abono to a customer's account. Recorded only
 * through App\Support\Ledger, never changed in place or deleted: a mistaken one is annulled
 * with a reason, and «Editar cobro» (Ledger::correct) annuls it and records the right one. Not in the Historial: each cobro keeps who received it and, if annulled, who and why.
 */
class Payment extends Model
{
    public const METHODS = ['efectivo' => 'Efectivo', 'transferencia' => 'Transferencia'];

    public const METHOD_COLORS = ['efectivo' => 'success', 'transferencia' => 'info'];

    protected $fillable = ['customer_id', 'order_id', 'amount', 'method', 'reference', 'paid_at', 'received_by'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** The order it was taken for (null for an abono to the account) */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    public function scopeValid(Builder $query): void
    {
        $query->whereNull('voided_at');
    }

    /** "Ana López", the order's name for a counter sale, or "Sin nombre" */
    public function payerLabel(): string
    {
        return $this->customer?->name ?? $this->order?->customerLabel() ?? 'Sin nombre';
    }
}
