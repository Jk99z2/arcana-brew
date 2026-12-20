<?php

namespace App\Models;

use App\Support\History;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A drink (or product) on the menu. Prices live in its presentaciones (MenuItemVariant). */
class MenuItem extends Model
{
    public const TONES = ['crema' => 'Crema', 'sage' => 'Salvia', 'tan' => 'Arena', 'bronze' => 'Bronce'];

    protected $fillable = ['name', 'description', 'tone', 'image', 'available', 'category', 'sort'];

    /** Presentaciones as they were just before a delete (the database removes them with the product) */
    public ?array $deletedVariants = null;

    protected function casts(): array
    {
        return ['sort' => 'integer', 'available' => 'boolean'];
    }

    public function variants(): HasMany
    {
        return $this->hasMany(MenuItemVariant::class)->orderBy('sort')->orderBy('id');
    }

    protected static function booted(): void
    {
        // New items go to the end of the menu
        static::creating(function (MenuItem $item) {
            $item->sort ??= (static::max('sort') ?? 0) + 1;
        });

        static::deleting(function (MenuItem $item) {
            $item->deletedVariants = History::variantsSnapshot($item);
        });

        // Historial (also deletes photos nothing references any more)
        static::created(fn (MenuItem $item) => History::recordProduct($item, 'created'));
        static::updated(fn (MenuItem $item) => History::recordProduct($item, 'updated'));
        static::deleted(fn (MenuItem $item) => History::recordProduct($item, 'deleted'));
    }
}
