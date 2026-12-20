<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** Receta: text and/or an uploaded file. Doesn't change prices or costs. */
class Recipe extends Model
{
    /** Uploads go to the private "local" disk, never to the public one */
    public const DISK = 'local';

    public const DIR = 'recetas';

    protected $fillable = ['menu_item_variant_id', 'title', 'ingredients', 'steps', 'notes', 'attachment', 'attachment_name'];

    public function variant(): BelongsTo
    {
        return $this->belongsTo(MenuItemVariant::class, 'menu_item_variant_id');
    }

    protected static function booted(): void
    {
        // The file goes with the recipe (or with the old file when it's replaced)
        static::updated(function (Recipe $recipe) {
            $old = $recipe->getOriginal('attachment');
            if ($recipe->wasChanged('attachment') && $old) {
                Storage::disk(self::DISK)->delete($old);
            }
        });
        static::deleted(function (Recipe $recipe) {
            if ($recipe->attachment) {
                Storage::disk(self::DISK)->delete($recipe->attachment);
            }
        });
    }
}
