<?php

namespace App\Support;

use App\Models\MenuItem;
use Illuminate\Support\Facades\DB;

/**
 * Site settings edited in Filament (Sitio page) plus the menu (Menú resource).
 *
 * Defaults come from config/cafe.php; saved values live in the `settings`
 * table and are merged on top. Uploads are stored on the "public" disk under
 * cafe/ and resolved to asset() paths ("storage/cafe/<file>") in all().
 */
class CafeSettings
{
    public const UPLOAD_DIR = 'cafe';

    /** Settings that hold a path on the "public" disk */
    public const FILES = ['hero_image', 'logo', 'favicon'];

    /** CSS variable => [label, default] */
    public const COLORS = [
        'verde'         => ['Verde principal', '#264429'],
        'verde-oscuro'  => ['Verde oscuro (hover)', '#1B3A26'],
        'verde-claro'   => ['Verde claro', '#4A7258'],
        'verde-claro2'  => ['Verde muy claro (botón desactivado)', '#8FB199'],
        'crema'         => ['Crema (fondo portada y encabezado)', '#F2E4C2'],
        'crema-claro'   => ['Crema claro (fondo de página)', '#FBF6E5'],
        'crema-oscuro'  => ['Crema oscuro (bordes)', '#E2D1AD'],
        'cafe'          => ['Café (texto principal)', '#382605'],
        'cafe-claro'    => ['Café claro', '#6A4A1A'],
        'cafe-claro2'   => ['Café muy claro', '#AE8B5E'],
        'tone-crema'    => ['Tarjeta: crema', '#F2E4C2'],
        'tone-sage'     => ['Tarjeta: salvia', '#BCCBB8'],
        'tone-tan'      => ['Tarjeta: arena', '#E9D3A8'],
        'tone-bronze'   => ['Tarjeta: bronce', '#D7B68A'],
    ];

    public const HEX = '/^#[0-9a-fA-F]{6}$/';

    private ?array $cache = null;

    /** Editable values as the Filament form sees them (file fields are disk paths or null). */
    public function defaults(): array
    {
        $c = config('cafe');

        return [
            'site_title'   => $c['name'].' · Café de especialidad',
            'name'         => $c['name'],
            'tagline'      => $c['tagline'],
            'about'        => $c['about'],
            'currency'     => $c['currency'],
            'whatsapp'     => (string) $c['whatsapp'],
            'address'      => $c['address'],
            'address_note' => 'Café • Comunidad • Buenas Vibras',
            'socials'      => $c['socials'],

            'hero_eyebrow' => 'Café de especialidad',
            'hero_title'   => "Buen café,\ngrandes momentos",
            'hero_text'    => $c['about'],
            'hero_button'  => 'Ver menú',

            'hero_image'   => null,
            'logo'         => null,
            'favicon'      => null,

            'colors'       => array_map(fn ($c) => $c[1], self::COLORS),
        ];
    }

    /** Values for the Filament form. */
    public function formState(): array
    {
        $defaults = $this->defaults();
        $stored = $this->stored();

        $state = array_replace($defaults, array_intersect_key($stored, $defaults));
        $state['colors'] = array_replace($defaults['colors'], $stored['colors'] ?? []);
        $state['socials'] = array_replace($defaults['socials'], $stored['socials'] ?? []);

        return $state;
    }

    /** Everything the public page needs, with image fields resolved to asset() paths. */
    public function all(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        return $this->cache = $this->resolve($this->formState(), $this->menu());
    }

    /**
     * Turn form state into what the public page needs: image fields become asset() paths
     * and colors are sanitized. Also used by the live preview with unsaved state.
     */
    public function resolve(array $s, array $menu): array
    {
        // Only valid hex reaches the <style> block, whatever is in the database or the draft
        foreach ($s['colors'] as $var => $hex) {
            if (! is_string($hex) || ! preg_match(self::HEX, $hex)) {
                $s['colors'][$var] = self::COLORS[$var][1] ?? '#000000';
            }
        }

        $s['hero_image'] = $this->asset($s['hero_image']) ?? 'img/hero-dog.jpg';
        $s['logo'] = $this->asset($s['logo']) ?? (file_exists(public_path('img/logo.png')) ? 'img/logo.png' : null);
        $s['favicon'] = $this->asset($s['favicon']);

        $s['menu'] = array_map(fn (array $item) => [
            'id'          => (string) $item['id'],
            'name'        => (string) $item['name'],
            'description' => (string) ($item['description'] ?? ''),
            'price'       => (float) $item['price'],
            'tone'        => array_key_exists($item['tone'] ?? '', MenuItem::TONES) ? $item['tone'] : 'crema',
            'image'       => $this->asset($item['image'] ?? null),
        ], $menu);

        return $s;
    }

    /** Menu rows as stored (image = disk path). */
    public function menu(): array
    {
        return MenuItem::orderBy('sort')->orderBy('id')->get()
            ->map(fn (MenuItem $item) => $item->only(['id', 'name', 'description', 'price', 'tone', 'image']))
            ->all();
    }

    /** Save form values, record them in the Historial and drop uploads nothing uses any more. */
    public function save(array $data, string $action = 'updated'): void
    {
        $before = $this->formState();
        $data = array_intersect_key($data, $this->defaults());

        DB::transaction(function () use ($data) {
            $now = now();
            DB::table('settings')->upsert(
                collect($data)->map(fn ($value, $key) => [
                    'key'        => $key,
                    'value'      => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->values()->all(),
                ['key'],
                ['value', 'updated_at'],
            );
        });

        $this->cache = null;
        History::recordSettings($before, $this->formState(), $action);
    }

    private function stored(): array
    {
        return DB::table('settings')->pluck('value', 'key')
            ->map(fn ($v) => json_decode($v, true))
            ->all();
    }

    /** Disk path -> asset() path. Full URLs (live preview of a fresh upload) pass through. */
    private function asset(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        return preg_match('#^https?://#', $path) ? $path : 'storage/'.$path;
    }
}
