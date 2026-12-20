<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Cliente: a coworker (or anyone) who orders. Kept out of the Historial, like orders. */
class Customer extends Model
{
    protected $fillable = ['name', 'phone', 'area', 'notes', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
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
        });
    }
}
