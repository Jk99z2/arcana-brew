<?php

namespace App\Models;

use App\Support\History;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Presentación: a drink in one container and temperature, with its own price, cost and photo. */
class MenuItemVariant extends Model
{
    public const CONTAINERS = ['pet' => 'Botella', 'vaso' => 'Vaso', 'vaso_papel' => 'Vaso de papel'];

    public const TEMPERATURES = ['frio' => 'Frío', 'caliente' => 'Caliente'];

    protected $fillable = ['menu_item_id', 'temperature', 'container', 'price', 'cost', 'image', 'available', 'sort'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'cost' => 'decimal:2', 'available' => 'boolean', 'sort' => 'integer'];
    }

    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class);
    }

    /** "Botella fría", "Vaso frío", "Vaso de papel caliente", "Vaso" */
    public static function label(?string $container, ?string $temperature): string
    {
        $name = self::CONTAINERS[$container] ?? (string) $container;
        if (! $temperature) {
            return $name;
        }
        $feminine = $container === 'pet';

        return $name.' '.match ($temperature) {
            'frio' => $feminine ? 'fría' : 'frío',
            'caliente' => 'caliente',
            default => $temperature,
        };
    }

    public function presentationLabel(): string
    {
        return self::label($this->container, $this->temperature);
    }

    /** Margin as a share of the price (0.52 = 52 %), or null without a cost or price. */
    public static function marginOf(mixed $price, mixed $cost): ?float
    {
        if (! is_numeric($price) || ! is_numeric($cost) || (float) $price <= 0) {
            return null;
        }

        return ((float) $price - (float) $cost) / (float) $price;
    }

    public function margin(): ?float
    {
        return self::marginOf($this->price, $this->cost);
    }

    protected static function booted(): void
    {
        static::creating(function (MenuItemVariant $variant) {
            $variant->sort ??= (static::where('menu_item_id', $variant->menu_item_id)->max('sort') ?? 0) + 1;
        });

        // Historial (also deletes photos nothing references any more)
        static::created(fn (MenuItemVariant $v) => History::recordVariant($v, 'created'));
        static::updated(fn (MenuItemVariant $v) => History::recordVariant($v, 'updated'));
        static::deleted(fn (MenuItemVariant $v) => History::recordVariant($v, 'deleted'));
    }
}
