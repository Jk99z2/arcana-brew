<?php

namespace App\Http\Controllers;

use App\Support\CafeSettings;
use App\Support\StructuredData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** robots.txt, sitemaps, llms.txt and the web app manifest, all built from the admin data. */
class SeoController extends Controller
{
    /** Crawlers allowed on the whole site except the admin (AI search, AI training, search engines). */
    public const AI_AGENTS = ['OAI-SearchBot', 'ChatGPT-User', 'PerplexityBot', 'FirecrawlAgent', 'AndiBot', 'ExaBot'];

    public const AI_TRAINING = ['GPTBot', 'Google-Extended', 'CCBot'];

    public const SEARCH_ENGINES = ['Googlebot', 'Bingbot'];

    private const PRIVATE_PATHS = ['/admin', '/livewire'];

    public function robots(): Response
    {
        // A crawler follows only the most specific group naming it, so every group repeats the rules
        $rules = fn (array $agents, array $extra = []) => implode("\n", [
            ...array_map(fn ($agent) => "User-agent: {$agent}", $agents),
            'Allow: /',
            ...$extra,
            ...array_map(fn ($path) => "Disallow: {$path}", self::PRIVATE_PATHS),
        ]);

        $body = implode("\n\n", [
            '# '.app(CafeSettings::class)->all()['name'],
            $rules(['*']),
            "# Allow AI search and agent use\n".$rules(self::AI_AGENTS),
            "# Allow AI training crawlers, including llms.txt\n".$rules(self::AI_TRAINING, ['Allow: /llms.txt']),
            "# Traditional search indexing\n".$rules(self::SEARCH_ENGINES),
            'Sitemap: '.url('/sitemap_index.xml'),
        ])."\n";

        return response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function sitemapIndex(CafeSettings $settings): Response
    {
        $lastmod = $settings->lastModified();

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n"
            .'  <sitemap>'."\n"
            .'    <loc>'.e(url('/sitemap.xml')).'</loc>'."\n"
            .($lastmod ? '    <lastmod>'.$lastmod->toAtomString().'</lastmod>'."\n" : '')
            .'  </sitemap>'."\n"
            .'</sitemapindex>'."\n";

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /** Pages, with the images shown on the home page (Google image sitemap extension). */
    public function sitemap(CafeSettings $settings): Response
    {
        $cafe = $settings->all();

        $images = array_values(array_unique(array_filter([
            asset($cafe['hero_image']),
            $cafe['logo'] ? asset($cafe['logo']) : null,
            ...array_map(fn ($item) => $item['image'] ? asset($item['image']) : null, $cafe['menu']),
            ...array_map(fn ($variant) => $variant['image'] ? asset($variant['image']) : null, array_merge([], ...array_column($cafe['menu'], 'variants'))),
        ])));

        $pages = [
            [url('/'), $settings->lastModified(), $images],
            [url('/aviso-de-privacidad'), $settings->lastModified(['privacy_text', 'legal_name', 'legal_email']), []],
            [url('/terminos'), $settings->lastModified(['terms_text', 'legal_name', 'legal_email']), []],
        ];

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">'."\n";
        foreach ($pages as [$loc, $lastmod, $pageImages]) {
            $xml .= "  <url>\n    <loc>".e($loc)."</loc>\n";
            $xml .= $lastmod ? '    <lastmod>'.$lastmod->toAtomString()."</lastmod>\n" : '';
            foreach ($pageImages as $image) {
                $xml .= "    <image:image>\n      <image:loc>".e($image)."</image:loc>\n    </image:image>\n";
            }
            $xml .= "  </url>\n";
        }
        $xml .= "</urlset>\n";

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /** https://llmstxt.org: a Markdown summary of the café for AI assistants. */
    public function llms(CafeSettings $settings): Response
    {
        $cafe = $settings->all();
        $money = fn (float $price) => $cafe['currency'].number_format($price, fmod($price, 1) ? 2 : 0);
        $line = fn (string $text) => trim(preg_replace('/\s+/u', ' ', $text));

        $out = ['# '.$line($cafe['name']), '', '> '.$line($cafe['about']), ''];
        $out[] = $line($cafe['tagline']).' Menú en línea con pedidos por WhatsApp: los clientes eligen productos en '.url('/').' y el pedido se envía por WhatsApp al café.';
        $out[] = '';

        $out[] = '## Menú';
        foreach ($cafe['menu_groups'] as $category => $items) {
            if ((string) $category !== '') {
                $out[] = '';
                $out[] = '### '.$line((string) $category);
            }
            foreach ($items as $item) {
                $prices = array_map(fn ($v) => $line($v['label']).' '.$money($v['price']), $item['variants']);
                $out[] = '- '.$line($item['name']).': '.implode(', ', $prices)
                    .(filled($item['description']) ? ' — '.$line($item['description']) : '')
                    .($item['available'] ? '' : ' (agotado por ahora)');
            }
        }
        $out[] = '';

        if (filled($cafe['hours'])) {
            $out[] = '## Horario';
            foreach (preg_split('/\R/u', trim($cafe['hours'])) as $row) {
                $out[] = '- '.$line($row);
            }
            $out[] = '';
        }

        $out[] = '## Ubicación y contacto';
        $out[] = '- Dirección: '.$line($cafe['address']);
        if (filled($cafe['maps_url'])) {
            $out[] = '- Mapa: '.$cafe['maps_url'];
        }
        $out[] = '- Pedidos por WhatsApp: https://wa.me/'.$cafe['whatsapp'];
        foreach (StructuredData::profiles($cafe['socials']) as $profile) {
            $out[] = '- Redes: '.$profile;
        }
        $out[] = '';

        $out[] = '## Páginas';
        $out[] = '- ['.$line($cafe['name']).']('.url('/').'): menú, precios y pedidos';
        $out[] = '- [Aviso de privacidad]('.url('/aviso-de-privacidad').')';
        $out[] = '- [Términos y condiciones]('.url('/terminos').')';

        return response(implode("\n", $out)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /**
     * Web app manifest: Android home-screen icon and colors. $startUrl is a customer's own
     * ordering link (/pedir/...), so the installed app opens there (OnlineOrderController),
     * or /admin for the staff's app (adminManifest()).
     */
    public function manifest(CafeSettings $settings, string $startUrl = '/', ?string $name = null): JsonResponse
    {
        $cafe = $settings->all();

        return response()->json([
            'name'             => $name ?? $cafe['name'],
            'short_name'       => mb_strimwidth($cafe['name'], 0, 12),
            'description'      => $cafe['about'],
            'lang'             => 'es-MX',
            'id'               => $startUrl,
            'start_url'        => $startUrl,
            'scope'            => '/',
            'display'          => 'standalone',
            'background_color' => $cafe['colors']['crema'],
            'theme_color'      => $cafe['colors']['verde'],
            'icons'            => [
                ['src' => asset($cafe['icons']['192']), 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => asset($cafe['icons']['512']), 'sizes' => '512x512', 'type' => 'image/png'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * The admin on the home screen (iPhone: Safari › Agregar a inicio on any /admin page):
     * opens at /admin as an app, so the bell's avisos work there. Public like the other
     * manifests, since browsers fetch them without cookies.
     */
    public function adminManifest(CafeSettings $settings): JsonResponse
    {
        return $this->manifest($settings, '/admin', $settings->all()['name'].' · Admin');
    }
}
