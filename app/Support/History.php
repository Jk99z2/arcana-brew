<?php

namespace App\Support;

use App\Models\MenuItem;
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
        'hero_button' => 'Portada: botón', 'hero_image' => 'Portada: imagen', 'logo' => 'Logo', 'favicon' => 'Ícono de pestaña',
        'description' => 'Descripción', 'price' => 'Precio', 'tone' => 'Color de tarjeta', 'image' => 'Foto',
    ];

    /** Fields holding a path on the "public" disk */
    public const FILE_FIELDS = ['hero_image', 'logo', 'favicon', 'image'];

    private const PRODUCT_FIELDS = ['name', 'description', 'price', 'tone', 'image'];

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
            // Keep the position so undoing a delete puts the product back where it was
            $changes['sort'] = [$item->getRawOriginal('sort'), null];
        }

        // Reordering only changes `sort`: not worth an entry
        if (! array_diff_key($changes, ['sort' => true])) {
            return;
        }

        self::record('producto', $item->getKey(), $item->getRawOriginal('name') ?: $item->name, self::$undoing ? 'restored' : $action, $changes);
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

        $item = MenuItem::find($revision->subject_id);

        self::$undoing = true;
        try {
            self::undoProduct($revision, $item, $old);
        } finally {
            self::$undoing = false;
        }
    }

    private static function undoProduct(Revision $revision, ?MenuItem $item, array $old): void
    {
        match (self::effectiveAction($revision)) {
            // Undo a creation: remove the product
            'created' => $item?->delete(),
            // Undo a deletion: bring it back with its old values and position
            'deleted' => MenuItem::create(Arr::only($old, [...self::PRODUCT_FIELDS, 'sort'])),
            // Undo an edit (canUndo() guarantees the product still exists)
            default => $item?->update(Arr::only($old, self::PRODUCT_FIELDS)),
        };
    }

    public static function canUndo(Revision $revision): bool
    {
        if ($revision->subject === 'sitio') {
            return true;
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

        $changes = array_diff_key($revision->changes, ['sort' => true]);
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

    private static function productSnapshot(array $attributes): array
    {
        $snap = Arr::only($attributes, self::PRODUCT_FIELDS);
        if (isset($snap['price'])) {
            $snap['price'] = number_format((float) $snap['price'], 2, '.', '');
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

    /** Keep the newest KEEP revisions and delete uploads nothing references any more. */
    private static function prune(): void
    {
        $cutoff = Revision::orderByDesc('id')->skip(self::KEEP)->value('id');
        if ($cutoff) {
            Revision::where('id', '<=', $cutoff)->delete();
        }

        $disk = Storage::disk('public');
        $used = self::referencedFiles();
        foreach ($disk->files(CafeSettings::UPLOAD_DIR) as $file) {
            if (! isset($used[$file])) {
                $disk->delete($file);
            }
        }
    }

    /** @return array<string, true> */
    private static function referencedFiles(): array
    {
        $paths = Arr::only(app(CafeSettings::class)->formState(), ['hero_image', 'logo', 'favicon']);
        $paths = [...array_values($paths), ...MenuItem::pluck('image')->all()];

        DB::table('revisions')->orderBy('id')->select('changes')->each(function ($row) use (&$paths) {
            foreach (json_decode($row->changes, true) as $field => [$old, $new]) {
                if (in_array($field, self::FILE_FIELDS, true)) {
                    $paths[] = $old;
                    $paths[] = $new;
                }
            }
        });

        return array_fill_keys(array_filter($paths, 'is_string'), true);
    }
}
