<?php

namespace App\Support;

use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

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
    public const FILES = ['hero_image', 'logo', 'favicon', 'share_image'];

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
            'hours'        => '',
            'maps_url'     => (string) ($c['maps_url'] ?? ''),

            'hero_eyebrow' => 'Café de especialidad',
            'hero_title'   => "Buen café,\ngrandes momentos",
            'hero_text'    => $c['about'],
            'hero_button'  => 'Ver menú',
            'hero_alt'     => 'Chihuahua de caricatura con una taza de café verde en la cabeza',

            'menu_eyebrow' => 'Nuestro menú',
            'menu_title'   => "Café, siempre\nuna buena idea",
            'menu_text'    => 'Desde clásicos hasta especialidades, tenemos algo para cada gusto.',
            'perk_1'       => 'Café de especialidad',
            'perk_2'       => 'Ingredientes de calidad',
            'perk_3'       => 'Hecho con pasión',
            'sticker'      => "Nos vemos\nen una taza",

            'legal_name'   => $c['legal']['name'],
            'legal_email'  => $c['legal']['email'],
            'privacy_text' => (string) file_get_contents(resource_path('legal/aviso-de-privacidad.md')),
            'terms_text'   => (string) file_get_contents(resource_path('legal/terminos.md')),

            'hero_image'   => null,
            'logo'         => null,
            'favicon'      => null,
            'share_image'  => null,

            'colors'       => array_map(fn ($c) => $c[1], self::COLORS),

            // Ventas: margin levels (% of the price) that color the margin in Menú
            'margin_low'   => 30,
            'margin_mid'   => 50,
            // Pedidos: first part of the order code (A-1220-7K)
            'order_code_prefix' => 'A',
            // Pedidos en línea: customers can order from the menu page (off = WhatsApp only)
            'online_orders' => true,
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

        // The page puts this prefix in the order code of its WhatsApp message
        $prefix = strtoupper((string) ($s['order_code_prefix'] ?? ''));
        $s['order_code_prefix'] = preg_match(OrderCode::PREFIX_RULE, $prefix) ? $prefix : 'A';
        // …and the month and day of the café's time zone, not the phone's
        $s['timezone'] = (string) config('app.timezone');
        $s['online_orders'] = (bool) ($s['online_orders'] ?? true);

        // The default hero also has a WebP copy (img/hero-dog.webp) served through <picture>
        $s['hero_webp'] = $s['hero_image'] ? null : 'img/hero-dog.webp';
        $s['hero_image'] = $this->asset($s['hero_image']) ?? 'img/hero-dog.jpg';
        $s['hero_size'] = $this->imageSize($s['hero_image']);
        $s['logo'] = $this->asset($s['logo']) ?? (file_exists(public_path('img/logo.png')) ? 'img/logo.png' : null);
        $s['logo_size'] = $s['logo'] ? $this->imageSize($s['logo']) : null;
        $s['icons'] = $this->icons($s['favicon']);
        $s['share_image'] = $this->asset($s['share_image']) ?? 'img/hero-dog.jpg';

        $s['menu'] = [];
        foreach ($menu as $item) {
            // Only presentaciones turned on reach the page; a product without any is left out
            $variants = [];
            foreach ($item['variants'] ?? [] as $i => $variant) {
                if (! ($variant['available'] ?? true) || ! is_numeric($variant['price'] ?? null)
                    || ! array_key_exists($variant['container'] ?? '', MenuItemVariant::CONTAINERS)) {
                    continue;
                }
                $variants[] = [
                    'id'    => (string) ($variant['id'] ?? $item['id'].'-'.$i),
                    'label' => MenuItemVariant::label($variant['container'], $variant['temperature'] ?? null),
                    'price' => (float) $variant['price'],
                    'image' => $this->asset($variant['image'] ?? null),
                ];
            }
            if (! $variants) {
                continue;
            }

            $s['menu'][] = [
                'id'          => (string) $item['id'],
                'name'        => (string) $item['name'],
                'description' => (string) ($item['description'] ?? ''),
                'price'       => min(array_column($variants, 'price')),
                'variants'    => $variants,
                'tone'        => array_key_exists($item['tone'] ?? '', MenuItem::TONES) ? $item['tone'] : 'crema',
                'image'       => $this->asset($item['image'] ?? null),
                'available'   => (bool) ($item['available'] ?? true),
                'category'    => trim((string) ($item['category'] ?? '')),
            ];
        }

        // Products grouped by category, groups in the order their first product appears
        $s['menu_groups'] = [];
        foreach ($s['menu'] as $item) {
            $s['menu_groups'][$item['category']][] = $item;
        }

        return $s;
    }

    /**
     * Path of a favicon size next to its 512 px master: cafe/abc.png -> cafe/abc-32.png.
     * See ImageOptimizer::storeFavicon().
     */
    public static function faviconVariant(string $master, int $size): string
    {
        return preg_replace('/\.png$/', "-{$size}.png", $master);
    }

    /** Latest change to the settings or the menu, for the sitemap's <lastmod>. */
    public function lastModified(?array $keys = null): ?\Illuminate\Support\Carbon
    {
        $settings = DB::table('settings')->when($keys, fn ($q) => $q->whereIn('key', $keys))->max('updated_at');
        $menu = $keys ? null : MenuItem::max('updated_at');
        $variants = $keys ? null : MenuItemVariant::max('updated_at');
        $dates = array_filter([$settings, $menu, $variants]);

        return $dates ? \Illuminate\Support\Carbon::parse(max($dates)) : null;
    }

    /** Menu rows as stored (image = disk path), each with its presentaciones. */
    public function menu(): array
    {
        return MenuItem::with('variants')->orderBy('sort')->orderBy('id')->get()
            ->map(fn (MenuItem $item) => [
                ...$item->only(['id', 'name', 'description', 'tone', 'image', 'available', 'category']),
                'variants' => $item->variants
                    ->map(fn (MenuItemVariant $v) => $v->only(['id', 'temperature', 'container', 'price', 'image', 'available']))
                    ->all(),
            ])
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

    /** asset() paths of the icon set: the uploaded favicon's sizes, or the defaults in img/icons. */
    private function icons(?string $favicon): array
    {
        $icons = [];

        // (Integer keys: PHP turns '512' into 512 anyway)
        foreach ([32, 96, 180, 192, 512] as $size) {
            $icons[$size] = $favicon && ! preg_match('#^https?://#', $favicon)
                ? $this->asset($size === 512 ? $favicon : self::faviconVariant($favicon, $size))
                : ($size === 180 ? 'img/icons/apple-touch-icon.png' : "img/icons/icon-{$size}.png");
        }

        return $icons;
    }

    /** [width, height] of an image under public/ (for width/height attributes), or null. */
    private function imageSize(?string $assetPath): ?array
    {
        if (! $assetPath || preg_match('#^https?://#', $assetPath)) {
            return null;
        }
        // Uploads are read from the disk itself rather than through the public/storage symlink
        $file = str_starts_with($assetPath, 'storage/')
            ? Storage::disk('public')->path(substr($assetPath, strlen('storage/')))
            : public_path($assetPath);
        $info = @getimagesize($file);

        return $info ? [$info[0], $info[1]] : null;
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
