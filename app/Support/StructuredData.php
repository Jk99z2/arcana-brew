<?php

namespace App\Support;

/**
 * Schema.org JSON-LD for the home page: the café as a local business (CafeOrCoffeeShop)
 * with its menu (sections = categories, items with MXN offers) plus the WebSite.
 * Opening hours are free text in the admin, so they're not mapped to openingHoursSpecification.
 */
class StructuredData
{
    public static function home(array $cafe): array
    {
        $home = url('/');
        $available = array_filter($cafe['menu'], fn ($item) => $item['available']);
        $prices = array_column(array_merge([], ...array_column($available ?: $cafe['menu'], 'variants')), 'price');

        $business = array_filter([
            '@type'          => 'CafeOrCoffeeShop',
            '@id'            => $home.'#cafe',
            'name'           => $cafe['name'],
            'description'    => $cafe['about'],
            'url'            => $home,
            'image'          => array_values(array_unique([asset($cafe['share_image']), asset($cafe['hero_image'])])),
            'logo'           => $cafe['logo'] ? asset($cafe['logo']) : asset($cafe['icons']['512']),
            'telephone'      => filled($cafe['whatsapp']) ? '+'.$cafe['whatsapp'] : null,
            'address'        => filled($cafe['address']) ? [
                '@type'          => 'PostalAddress',
                'streetAddress'  => $cafe['address'],
                'addressCountry' => 'MX',
            ] : null,
            'hasMap'         => filled($cafe['maps_url']) ? $cafe['maps_url'] : null,
            'geo'            => self::geo((string) $cafe['maps_url']),
            'sameAs'         => self::profiles($cafe['socials']) ?: null,
            'servesCuisine'  => 'Café',
            'priceRange'     => $prices ? self::money($cafe, min($prices)).'–'.self::money($cafe, max($prices)) : null,
            'acceptsReservations' => false,
            'hasMenu'        => $cafe['menu'] ? self::menu($cafe) : null,
        ], fn ($value) => $value !== null);

        return [
            '@context' => 'https://schema.org',
            '@graph'   => [
                $business,
                [
                    '@type'      => 'WebSite',
                    '@id'        => $home.'#website',
                    'name'       => $cafe['name'],
                    'url'        => $home,
                    'inLanguage' => 'es-MX',
                    'publisher'  => ['@id' => $home.'#cafe'],
                ],
            ],
        ];
    }

    /** JSON for a <script type="application/ld+json">: < > & ' " escaped so it can't close the tag. */
    public static function encode(array $data): string
    {
        return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    }

    private static function menu(array $cafe): array
    {
        $menu = ['@type' => 'Menu', 'name' => 'Menú', 'inLanguage' => 'es-MX'];
        $groups = $cafe['menu_groups'];

        // No categories at all: items straight on the menu
        if (array_keys($groups) === ['']) {
            return $menu + ['hasMenuItem' => array_map(fn ($item) => self::item($cafe, $item), $groups[''])];
        }

        $menu['hasMenuSection'] = [];
        foreach ($groups as $category => $items) {
            $menu['hasMenuSection'][] = [
                '@type'       => 'MenuSection',
                'name'        => (string) $category !== '' ? (string) $category : 'Otros',
                'hasMenuItem' => array_map(fn ($item) => self::item($cafe, $item), $items),
            ];
        }

        return $menu;
    }

    private static function item(array $cafe, array $item): array
    {
        return array_filter([
            '@type'       => 'MenuItem',
            'name'        => $item['name'],
            'description' => filled($item['description']) ? $item['description'] : null,
            'image'       => $item['image'] ? asset($item['image']) : null,
            'offers'      => count($item['variants']) === 1
                ? self::offer($item, $item['variants'][0])
                : array_map(fn ($variant) => ['name' => $variant['label']] + self::offer($item, $variant), $item['variants']),
        ], fn ($value) => $value !== null);
    }

    /** One presentación (botella, vaso...) as an Offer */
    private static function offer(array $item, array $variant): array
    {
        return [
            '@type'         => 'Offer',
            'price'         => number_format($variant['price'], 2, '.', ''),
            'priceCurrency' => 'MXN',
            'availability'  => $item['available'] ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
        ];
    }

    /**
     * Coordinates from a Google Maps place URL: the pin (!3d<lat>!4d<lng>) when present,
     * otherwise the map center (@<lat>,<lng>). Short links (maps.app.goo.gl) carry none.
     */
    public static function geo(string $mapsUrl): ?array
    {
        if (! preg_match('/!3d(-?\d{1,2}\.\d+)!4d(-?\d{1,3}\.\d+)/', $mapsUrl, $m)
            && ! preg_match('/@(-?\d{1,2}\.\d+),(-?\d{1,3}\.\d+)/', $mapsUrl, $m)) {
            return null;
        }
        [$lat, $lng] = [(float) $m[1], (float) $m[2]];
        if (abs($lat) > 90 || abs($lng) > 180) {
            return null;
        }

        return ['@type' => 'GeoCoordinates', 'latitude' => $lat, 'longitude' => $lng];
    }

    /** Profile URLs only: the defaults (https://instagram.com/, https://tiktok.com/@) are placeholders. */
    public static function profiles(array $socials): array
    {
        return array_values(array_filter($socials, function ($url) {
            $path = trim((string) parse_url((string) $url, PHP_URL_PATH), '/@');

            return filled($url) && filter_var($url, FILTER_VALIDATE_URL) && $path !== '';
        }));
    }

    private static function money(array $cafe, float $price): string
    {
        return $cafe['currency'].number_format($price, fmod($price, 1) ? 2 : 0);
    }
}
