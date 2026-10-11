<?php

namespace App\Models;

use App\Support\History;
use Illuminate\Database\Eloquent\Model;

class MenuItem extends Model
{
    public const TONES = ['crema' => 'Crema', 'sage' => 'Salvia', 'tan' => 'Arena', 'bronze' => 'Bronce'];

    protected $fillable = ['name', 'description', 'price', 'tone', 'image', 'available', 'category', 'sort'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'sort' => 'integer', 'available' => 'boolean'];
    }

    protected static function booted(): void
    {
        // New items go to the end of the menu
        static::creating(function (MenuItem $item) {
            $item->sort ??= (static::max('sort') ?? 0) + 1;
        });

        // Historial (also deletes photos nothing references any more)
        static::created(fn (MenuItem $item) => History::recordProduct($item, 'created'));
        static::updated(fn (MenuItem $item) => History::recordProduct($item, 'updated'));
        static::deleted(fn (MenuItem $item) => History::recordProduct($item, 'deleted'));
    }
}
