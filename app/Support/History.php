<?php

namespace App\Support;

use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Models\Revision;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Historial: records every admin change and can undo it.
 *
 * Uploaded files stay on disk while the current site or any kept revision
 * still points at them, so undoing a photo change brings the photo back.
 */
class History
{
    /** Revisions kept; older ones are pruned along with files only they referenced. */
    public const KEEP = 300;

    public const ACTIONS = ['created' => 'Creó', 'updated' => 'Editó', 'deleted' => 'Eliminó', 'restored' => 'Deshizo un cambio'];

    /** Field labels shown in the Historial */
    public const LABELS = [
        'site_title' => 'Título de la página', 'name' => 'Nombre', 'tagline' => 'Lema', 'about' => 'Nosotros',
        'currency' => 'Moneda', 'whatsapp' => 'WhatsApp', 'address' => 'Dirección', 'address_note' => 'Texto bajo la dirección',
        'socials.instagram' => 'Instagram', 'socials.facebook' => 'Facebook', 'socials.tiktok' => 'TikTok',
        'hero_eyebrow' => 'Portada: texto pequeño', 'hero_title' => 'Portada: título', 'hero_text' => 'Portada: párrafo',
        'hero_button' => 'Portada: botón',
        'menu_eyebrow' => 'Menú: texto pequeño', 'menu_title' => 'Menú: título', 'menu_text' => 'Menú: texto',
        'perk_1' => 'Franja: texto 1', 'perk_2' => 'Franja: texto 2', 'perk_3' => 'Franja: texto 3', 'sticker' => 'Franja: sticker', 'hero_image' => 'Portada: imagen', 'logo' => 'Logo', 'favicon' => 'Ícono de pestaña',
        'share_image' => 'Imagen para compartir', 'hero_alt' => 'Portada: descripción de la imagen',
        'legal_name' => 'Legal: responsable', 'legal_email' => 'Legal: correo',
        'privacy_text' => 'Aviso de privacidad', 'terms_text' => 'Términos y condiciones', 'hours' => 'Horario', 'maps_url' => 'Enlace de Google Maps',
        'description' => 'Descripción', 'price' => 'Precio', 'tone' => 'Color de tarjeta', 'image' => 'Foto',
        'available' => 'Disponible', 'category' => 'Categoría',
        'cost' => 'Costo', 'temperature' => 'Temperatura', 'container' => 'Envase', 'variants' => 'Presentaciones',
        'margin_low' => 'Ventas: margen bajo', 'margin_mid' => 'Ventas: margen bueno',
        'online_orders' => 'Ventas: pedidos en línea',
    ];

    /** Subjects of the Historial: what each kind of revision is about */
    public const SUBJECTS = ['sitio' => 'Sitio', 'producto' => 'Producto', 'presentacion' => 'Presentación'];

    /** Fields holding a path on the "public" disk */
    public const FILE_FIELDS = ['hero_image', 'logo', 'favicon', 'share_image', 'image'];

    // (Revisions from before presentaciones also hold `price`: shown, but no longer undone)
    private const PRODUCT_FIELDS = ['name', 'description', 'tone', 'image', 'available', 'category'];

    private const VARIANT_FIELDS = ['temperature', 'container', 'price', 'cost', 'image', 'available'];

    /** Set while undo() runs so the resulting product change is labelled as an undo */
    private static bool $undoing = false;

    public static function label(string $field): string
    {
        if (str_starts_with($field, 'colors.')) {
            return 'Color: '.(CafeSettings::COLORS[substr($field, 7)][0] ?? substr($field, 7));
        }

        return self::LABELS[$field] ?? $field;
    }

    public static function recordSettings(array $before, array $after, string $action = 'updated'): void
    {
        $changes = self::diff(Arr::dot($before), Arr::dot($after));
        if ($changes) {
            self::record('sitio', null, 'Sitio', $action, $changes);
        }
    }

    public static function recordProduct(MenuItem $item, string $action): void
    {
        $old = $action === 'created' ? [] : self::productSnapshot($item->getRawOriginal());
        $new = $action === 'deleted' ? [] : self::productSnapshot($item->getAttributes());

        $changes = self::diff($old, $new);
        if ($action === 'deleted') {
            // Keep the position so undoing a delete puts the product back where it was,
            // and its presentaciones (the database deletes them with the product)
            $changes['sort'] = [$item->getRawOriginal('sort'), null];
            if ($item->deletedVariants) {
                $changes['variants'] = [$item->deletedVariants, null];
            }
        }

        // Reordering only changes `sort`: not worth an entry
        if (! array_diff_key($changes, ['sort' => true])) {
            return;
        }

        self::record('producto', $item->getKey(), $item->getRawOriginal('name') ?: $item->name, self::$undoing ? 'restored' : $action, $changes);
    }

    public static function recordVariant(MenuItemVariant $variant, string $action): void
    {
        $old = $action === 'created' ? [] : self::variantFields($variant->getRawOriginal());
        $new = $action === 'deleted' ? [] : self::variantFields($variant->getAttributes());

        $changes = self::diff($old, $new);
        // Reordering only changes `sort`: not worth an entry
        if (! $changes) {
            return;
        }
        if ($action === 'deleted') {
            // Undoing a delete needs the product and the position
            $changes['menu_item_id'] = [$variant->getRawOriginal('menu_item_id'), null];
            $changes['sort'] = [$variant->getRawOriginal('sort'), null];
        }

        // A product deleted with all its presentaciones is one entry (recordProduct), not one per presentación
        $item = MenuItem::find($variant->getRawOriginal('menu_item_id') ?? $variant->menu_item_id);
        if ($action === 'deleted' && ! $item) {
            return;
        }

        $label = ($item?->name ?? 'Producto').' · '.MenuItemVariant::label(
            $variant->getRawOriginal('container') ?? $variant->container,
            $variant->getRawOriginal('temperature') ?? $variant->temperature,
        );

        self::record('presentacion', $variant->getKey(), $label, self::$undoing ? 'restored' : $action, $changes);
    }

    /** Presentaciones of a product, as stored, for a delete revision. */
    public static function variantsSnapshot(MenuItem $item): array
    {
        return $item->variants()->get()
            ->map(fn (MenuItemVariant $v) => [...self::variantFields($v->getAttributes()), 'sort' => $v->sort])
            ->all();
    }

    /** Apply the "old" side of a revision. The undo is itself recorded. */
    public static function undo(Revision $revision): void
    {
        $old = array_map(fn ($pair) => $pair[0], $revision->changes);

        if ($revision->subject === 'sitio') {
            $settings = app(CafeSettings::class);
            $state = Arr::dot($settings->formState());
            foreach ($old as $field => $value) {
                $state[$field] = $value;
            }
            $settings->save(Arr::undot($state), 'restored');

            return;
        }

        self::$undoing = true;
        try {
            if ($revision->subject === 'presentacion') {
                self::undoVariant($revision, MenuItemVariant::find($revision->subject_id), $old);
            } else {
                self::undoProduct($revision, MenuItem::find($revision->subject_id), $old);
            }
        } finally {
            self::$undoing = false;
        }
    }

    private static function undoVariant(Revision $revision, ?MenuItemVariant $variant, array $old): void
    {
        match (self::effectiveAction($revision)) {
            'created' => $variant?->delete(),
            'deleted' => MenuItemVariant::create(Arr::only($old, [...self::VARIANT_FIELDS, 'menu_item_id', 'sort'])),
            default => $variant?->update(Arr::only($old, self::VARIANT_FIELDS)),
        };
    }

    private static function undoProduct(Revision $revision, ?MenuItem $item, array $old): void
    {
        match (self::effectiveAction($revision)) {
            // Undo a creation: remove the product
            'created' => $item?->delete(),
            // Undo a deletion: bring it back with its old values, position and presentaciones
            'deleted' => self::restoreProduct($old),
            // Undo an edit (canUndo() guarantees the product still exists)
            default => $item?->update(Arr::only($old, self::PRODUCT_FIELDS)),
        };
    }

    private static function restoreProduct(array $old): void
    {
        $item = MenuItem::create(Arr::only($old, [...self::PRODUCT_FIELDS, 'sort']));

        // Quietly: the product's own entry already says it came back
        MenuItemVariant::withoutEvents(function () use ($item, $old) {
            foreach ((array) ($old['variants'] ?? []) as $variant) {
                $item->variants()->create(Arr::only($variant, [...self::VARIANT_FIELDS, 'sort']));
            }
        });
    }

    public static function canUndo(Revision $revision): bool
    {
        if ($revision->subject === 'sitio') {
            return true;
        }

        if ($revision->subject === 'presentacion') {
            $exists = MenuItemVariant::whereKey($revision->subject_id)->exists();
            $productId = $revision->changes['menu_item_id'][0] ?? null;

            return match (self::effectiveAction($revision)) {
                'created' => $exists,
                // The product must still be there, without another presentación in that place
                'deleted' => ! $exists && $productId && MenuItem::whereKey($productId)->exists()
                    && MenuItemVariant::where('menu_item_id', $productId)
                        ->where('container', $revision->changes['container'][0] ?? null)
                        ->where('temperature', $revision->changes['temperature'][0] ?? null)
                        ->doesntExist(),
                default => $exists,
            };
        }

        $exists = MenuItem::whereKey($revision->subject_id)->exists();

        return match (self::effectiveAction($revision)) {
            'created' => $exists,
            'deleted' => ! $exists,
            default => $exists,
        };
    }

    /** What a product revision did; an undo ("restored") is classified by which side is empty. */
    private static function effectiveAction(Revision $revision): string
    {
        if ($revision->action !== 'restored') {
            return $revision->action;
        }

        $changes = array_diff_key($revision->changes, ['sort' => true, 'menu_item_id' => true, 'variants' => true]);
        $olds = array_filter(array_column($changes, 0), fn ($v) => $v !== null);
        $news = array_filter(array_column($changes, 1), fn ($v) => $v !== null);

        return match (true) {
            ! $olds => 'created',
            ! $news => 'deleted',
            default => 'updated',
        };
    }

    private static function record(string $subject, ?int $subjectId, string $label, string $action, array $changes): void
    {
        Revision::create([
            'user_id'    => auth()->id(),
            'subject'    => $subject,
            'subject_id' => $subjectId,
            'label'      => mb_substr($label, 0, 120),
            'action'     => $action,
            'changes'    => $changes,
        ]);

        self::prune();
    }

    private static function variantFields(array $attributes): array
    {
        $snap = Arr::only($attributes, self::VARIANT_FIELDS);
        foreach (['price', 'cost'] as $money) {
            if (array_key_exists($money, $snap)) {
                $snap[$money] = is_numeric($snap[$money]) ? number_format((float) $snap[$money], 2, '.', '') : null;
            }
        }
        if (array_key_exists('available', $snap)) {
            $snap['available'] = (bool) $snap['available'];
        }
        if (array_key_exists('temperature', $snap)) {
            $snap['temperature'] = filled($snap['temperature']) ? $snap['temperature'] : null;
        }

        return $snap;
    }

    private static function productSnapshot(array $attributes): array
    {
        $snap = Arr::only($attributes, self::PRODUCT_FIELDS);
        if (array_key_exists('available', $snap)) {
            $snap['available'] = (bool) $snap['available'];
        }
        if (array_key_exists('category', $snap)) {
            $snap['category'] = filled($snap['category']) ? $snap['category'] : null;
        }

        return $snap;
    }

    /** {field: [old, new]} for fields whose value changed */
    private static function diff(array $old, array $new): array
    {
        $changes = [];
        foreach (array_unique([...array_keys($old), ...array_keys($new)]) as $field) {
            $a = $old[$field] ?? null;
            $b = $new[$field] ?? null;
            if ((string) json_encode($a) !== (string) json_encode($b)) {
                $changes[$field] = [$a, $b];
            }
        }

        return $changes;
    }

    /** Keep the newest KEEP revisions and delete (older) uploads nothing references any more. */
    private static function prune(): void
    {
        $cutoff = Revision::orderByDesc('id')->skip(self::KEEP)->value('id');
        if ($cutoff) {
            Revision::where('id', '<=', $cutoff)->delete();
        }

        // Uploads younger than an hour are kept: a save in progress may not have stored their
        // path yet (a product's photo is on disk before its presentaciones' rows exist)
        $disk = Storage::disk('public');
        $used = self::referencedFiles();
        $cutoff = now()->subHour()->getTimestamp();
        foreach ($disk->files(CafeSettings::UPLOAD_DIR) as $file) {
            if (! isset($used[$file]) && $disk->lastModified($file) < $cutoff) {
                $disk->delete($file);
            }
        }
    }

    /** @return array<string, true> */
    private static function referencedFiles(): array
    {
        $paths = Arr::only(app(CafeSettings::class)->formState(), CafeSettings::FILES);
        $paths = [...array_values($paths), ...MenuItem::pluck('image')->all(), ...MenuItemVariant::pluck('image')->all()];

        DB::table('revisions')->orderBy('id')->select('changes')->each(function ($row) use (&$paths) {
            foreach (json_decode($row->changes, true) as $field => [$old, $new]) {
                if (in_array($field, self::FILE_FIELDS, true)) {
                    $paths[] = $old;
                    $paths[] = $new;
                }
                // A deleted product keeps its presentaciones' photos for an undo
                if ($field === 'variants' && is_array($old)) {
                    foreach ($old as $variant) {
                        $paths[] = $variant['image'] ?? null;
                    }
                }
            }
        });

        // A favicon is a set: its master path plus the generated sizes next to it
        $settings = DB::table('revisions')->where('subject', 'sitio')->pluck('changes')
            ->flatMap(fn ($changes) => (array) (json_decode($changes, true)['favicon'] ?? []));
        $favicons = $settings->push(app(CafeSettings::class)->formState()['favicon'])->filter(fn ($p) => is_string($p) && str_ends_with($p, '.png'));
        foreach ($favicons as $master) {
            foreach (ImageOptimizer::FAVICON_SIZES as $size) {
                $paths[] = CafeSettings::faviconVariant($master, $size);
            }
        }

        return array_fill_keys(array_filter($paths, 'is_string'), true);
    }
}
