<?php

namespace App\Models;

use App\Support\OrderTotals;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Cliente: a coworker (or anyone) who orders. Kept out of the Historial, like orders.
 * balance and owing_since are written only by App\Support\Ledger: balance > 0 is what they
 * owe on delivered orders, < 0 is money in their favor (a favor).
 */
class Customer extends Model
{
    protected $fillable = ['name', 'phone', 'area', 'credit_limit', 'notes', 'active'];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'credit_limit' => 'decimal:2',
            'balance' => 'decimal:2',
            'owing_since' => 'datetime',
        ];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function owes(): bool
    {
        return OrderTotals::cents($this->balance) > 0;
    }

    /** "Debe $120", "$30 a favor" or "Al corriente" */
    public function balanceLabel(): string
    {
        $cents = OrderTotals::cents($this->balance);

        return match (true) {
            $cents > 0 => 'Debe '.OrderTotals::format($this->balance),
            $cents < 0 => OrderTotals::format(-$cents / 100).' a favor',
            default => 'Al corriente',
        };
    }

    /** "Ana López · Contabilidad" */
    public function label(): string
    {
        return $this->area ? "{$this->name} · {$this->area}" : $this->name;
    }

    protected static function booted(): void
    {
        // Orders keep the name they were taken with; a renamed customer only changes new ones
        static::saving(function (Customer $customer) {
            $customer->name = trim((string) $customer->name);
            $customer->area = filled($customer->area) ? trim($customer->area) : null;
            $customer->phone = filled($customer->phone) ? trim($customer->phone) : null;
            $customer->credit_limit = filled($customer->credit_limit) && $customer->credit_limit > 0 ? $customer->credit_limit : null;
        });
    }
}
