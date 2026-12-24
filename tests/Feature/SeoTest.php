<?php

namespace Tests\Feature;

use App\Http\Controllers\SeoController;
use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Models\User;
use App\Support\CafeSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SeoTest extends TestCase
{
    use RefreshDatabase;

    private function settings(): CafeSettings
    {
        return new CafeSettings;
    }

    /** @return array<string, mixed> the JSON-LD graph node of the given @type */
    private function jsonLd(TestResponse $response, string $type): array
    {
        $this->assertSame(1, preg_match('#<script type="application/ld\+json">(.+?)</script>#s', $response->getContent(), $m), 'one JSON-LD block');
        $data = json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('https://schema.org', $data['@context']);

        return collect($data['@graph'])->firstWhere('@type', $type);
    }

    // --- robots.txt, sitemaps, llms.txt, manifest -----------------------------------------

    public function test_robots_txt_allows_search_and_ai_crawlers_blocks_the_admin_and_lists_the_sitemap(): void
    {
        $response = $this->get('/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
        $robots = $response->getContent();

        $groups = preg_split('/\n\s*\n/', trim($robots));
        $agentsIn = fn (string $group) => preg_match_all('/^User-agent: (.+)$/m', $group, $m) ? $m[1] : [];

        $expected = [['*'], SeoController::AI_AGENTS, SeoController::AI_TRAINING, SeoController::SEARCH_ENGINES];
        $found = array_values(array_filter(array_map($agentsIn, $groups)));
        $this->assertSame($expected, $found);
        $this->assertContains('GPTBot', SeoController::AI_TRAINING);
        $this->assertSame(['Google-Extended', 'CCBot'], array_slice(SeoController::AI_TRAINING, 1));

        foreach ($groups as $group) {
            if ($agentsIn($group)) {
                $this->assertStringContainsString("Allow: /\n", $group."\n");
                $this->assertStringContainsString('Disallow: /admin', $group);
                $this->assertStringContainsString('Disallow: /livewire', $group);
            }
        }
        $this->assertMatchesRegularExpression('/User-agent: CCBot\nAllow: \/\nAllow: \/llms\.txt/', $robots);
        $this->assertStringContainsString('# Allow AI search and agent use', $robots);
        $this->assertStringEndsWith('Sitemap: '.url('/sitemap_index.xml')."\n", $robots);
    }

    public function test_sitemap_index_points_to_the_sitemap(): void
    {
        $xml = simplexml_load_string($this->get('/sitemap_index.xml')->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent());

        $this->assertSame('sitemapindex', $xml->getName());
        $this->assertCount(1, $xml->sitemap);
        $this->assertSame(url('/sitemap.xml'), (string) $xml->sitemap->loc);
        $this->assertNotFalse(\DateTime::createFromFormat(DATE_ATOM, (string) $xml->sitemap->lastmod), 'W3C date');
    }

    public function test_sitemap_lists_the_pages_and_the_images_on_the_home_page(): void
    {
        MenuItem::where('name', 'Americano')->update(['image' => 'cafe/americano.webp']);
        MenuItemVariant::where('container', 'pet')->whereHas('menuItem', fn ($q) => $q->where('name', 'Cold brew latte natural'))->update(['image' => 'cafe/botella.webp']);
        $this->settings()->save(['logo' => 'cafe/logo.webp']);

        $xml = simplexml_load_string($this->get('/sitemap.xml')->assertOk()->getContent());
        $xml->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $xml->registerXPathNamespace('image', 'http://www.google.com/schemas/sitemap-image/1.1');

        $locs = array_map('strval', $xml->xpath('//s:url/s:loc'));
        $this->assertSame([url('/'), url('/aviso-de-privacidad'), url('/terminos')], $locs);

        $images = array_map('strval', $xml->xpath('//s:url[s:loc="'.url('/').'"]/image:image/image:loc'));
        $this->assertSame([asset('img/hero-dog.jpg'), asset('storage/cafe/logo.webp'), asset('storage/cafe/americano.webp'), asset('storage/cafe/botella.webp')], $images);
        $this->assertSame([], $xml->xpath('//s:url[s:loc="'.url('/terminos').'"]/image:image'));
    }

    public function test_llms_txt_summarizes_the_cafe_menu_hours_and_contact(): void
    {
        MenuItem::where('name', 'Latte natural')->update(['available' => false]);
        MenuItemVariant::where('container', 'vaso_papel')->whereHas('menuItem', fn ($q) => $q->where('name', 'Americano'))->update(['available' => true]);
        $this->settings()->save([
            'hours'    => "Lunes a viernes: 7:00 – 20:00\nSábado: 8:00 – 14:00",
            'maps_url' => 'https://maps.app.goo.gl/abc',
            'socials'  => ['instagram' => 'https://instagram.com/arcanabrew', 'facebook' => 'https://facebook.com/', 'tiktok' => ''],
        ]);

        $txt = $this->get('/llms.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->getContent();

        $this->assertStringStartsWith("# Arcana Brew\n\n> En Arcana Brew creemos en el poder de una buena taza.", $txt);
        $this->assertStringContainsString("## Menú\n\n### Cold brew latte\n- Cold brew latte natural: Botella fría $45 — Cold brew con leche fría.", $txt);
        $this->assertStringContainsString('- Latte natural: Vaso frío $40 — Espresso con leche. (agotado por ahora)', $txt);
        $this->assertStringContainsString('- Americano: Vaso frío $30, Vaso de papel caliente $25 — Espresso y agua.', $txt);
        $this->assertStringNotContainsString('Capuchino', $txt, 'products with every presentación off are left out');
        $this->assertStringContainsString("## Horario\n- Lunes a viernes: 7:00 – 20:00\n- Sábado: 8:00 – 14:00", $txt);
        $this->assertStringContainsString('- Mapa: https://maps.app.goo.gl/abc', $txt);
        $this->assertStringContainsString('- Pedidos por WhatsApp: https://wa.me/523141234567', $txt);
        $this->assertStringContainsString('- Redes: https://instagram.com/arcanabrew', $txt);
        $this->assertStringNotContainsString('https://facebook.com/', $txt, 'placeholder profiles are left out');
        $this->assertStringContainsString('- [Aviso de privacidad]('.url('/aviso-de-privacidad').')', $txt);
    }

    public function test_web_manifest(): void
    {
        $this->get('/site.webmanifest')->assertOk()
            ->assertHeader('Content-Type', 'application/manifest+json')
            ->assertJson([
                'name'             => 'Arcana Brew',
                'lang'             => 'es-MX',
                'start_url'        => '/',
                'background_color' => '#F2E4C2',
                'theme_color'      => '#264429',
                'icons'            => [
                    ['src' => asset('img/icons/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png'],
                    ['src' => asset('img/icons/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png'],
                ],
            ]);
    }

    public function test_admin_has_the_home_screen_icon_and_its_own_manifest(): void
    {
        // iPhone draws the first letter of the title (T for Tablero) when apple-touch-icon is missing
        $head = fn (TestResponse $response) => $response->assertOk()
            ->assertSee('<link rel="icon" href="'.asset('img/icons/icon-32.png').'" sizes="32x32" type="image/png">', false)
            ->assertSee('<link rel="apple-touch-icon" href="'.asset('img/icons/apple-touch-icon.png').'">', false)
            ->assertSee('<link rel="manifest" href="'.url('/admin/app.webmanifest').'">', false)
            ->assertSee('<meta name="apple-mobile-web-app-title" content="Arcana Brew">', false);

        $head($this->get('/admin/login'));
        $this->actingAs(User::factory()->create());
        $head($this->get('/admin'));
        $head($this->get('/admin/sitio'));

        $this->get('/admin/app.webmanifest')->assertOk()
            ->assertHeader('Content-Type', 'application/manifest+json')
            ->assertJson([
                'name'       => 'Arcana Brew · Admin',
                'short_name' => 'Arcana Brew',
                'id'         => '/admin',
                'start_url'  => '/admin',
                'display'    => 'standalone',
                'icons'      => [
                    ['src' => asset('img/icons/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png'],
                    ['src' => asset('img/icons/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png'],
                ],
            ]);
    }

    public function test_uploaded_favicon_is_the_admin_home_screen_icon_too(): void
    {
        (new CafeSettings)->save(['favicon' => 'cafe/icono.png']);

        $this->get('/admin/login')
            ->assertSee('<link rel="apple-touch-icon" href="'.asset('storage/cafe/icono-180.png').'">', false);
    }

    // --- Home page head ---------------------------------------------------------------------

    public function test_home_head_has_canonical_language_icons_and_self_hosted_fonts(): void
    {
        $this->get('/?utm_source=whatsapp&fbclid=x')->assertOk()
            ->assertSee('<html lang="es-MX">', false)
            ->assertSee('<link rel="canonical" href="'.url('/').'">', false)
            ->assertSee('<meta property="og:url" content="'.url('/').'">', false)
            ->assertDontSee('name="robots"', false)
            ->assertSee('<link rel="icon" href="'.asset('img/icons/icon-32.png').'" sizes="32x32" type="image/png">', false)
            ->assertSee('<link rel="icon" href="'.asset('img/icons/icon-96.png').'" sizes="96x96" type="image/png">', false)
            ->assertSee('<link rel="apple-touch-icon" href="'.asset('img/icons/apple-touch-icon.png').'">', false)
            ->assertSee('<link rel="manifest" href="'.url('/site.webmanifest').'">', false)
            ->assertSee('<link rel="preload" href="'.asset('assets/fonts/titan-one-v17-latin.woff2').'" as="font" type="font/woff2" crossorigin>', false)
            ->assertDontSee('fonts.googleapis.com', false)
            ->assertDontSee('fonts.gstatic.com', false);

        foreach (['img/icons/icon-32.png', 'img/icons/icon-96.png', 'img/icons/apple-touch-icon.png', 'img/icons/icon-192.png', 'img/icons/icon-512.png', 'assets/fonts/titan-one-v17-latin.woff2', 'assets/fonts/nunito-v32-latin.woff2', 'img/hero-dog.webp'] as $file) {
            $this->assertFileExists(public_path($file));
        }
    }

    public function test_default_hero_is_webp_with_fallback_size_alt_and_priority(): void
    {
        $this->get('/')
            ->assertSee('<source srcset="'.asset('img/hero-dog.webp').'" type="image/webp">', false)
            ->assertSee('src="'.asset('img/hero-dog.jpg').'" alt="Chihuahua de caricatura con una taza de café verde en la cabeza"', false)
            ->assertSee('width="1719" height="1678"', false)
            ->assertSee('fetchpriority="high"', false)
            ->assertDontSee('<div class="hero__art"  aria-hidden="true"', false);

        // An uploaded hero is already WebP: no <source>; an empty alt marks the image decorative
        $this->settings()->save(['hero_image' => 'cafe/hero.webp', 'hero_alt' => '']);
        $this->get('/')
            ->assertDontSee('type="image/webp"', false)
            ->assertSee('src="'.asset('storage/cafe/hero.webp').'" alt=""', false)
            ->assertSee('aria-hidden="true"', false);
    }

    // --- Structured data --------------------------------------------------------------------

    public function test_structured_data_describes_the_cafe_and_its_menu(): void
    {
        MenuItem::where('name', 'Latte natural')->update(['available' => false]);
        MenuItemVariant::where('container', 'vaso_papel')->whereHas('menuItem', fn ($q) => $q->where('name', 'Americano'))->update(['available' => true]);
        $this->settings()->save([
            'address'  => 'Av. Principal 12, Manzanillo, Col.',
            'maps_url' => 'https://maps.app.goo.gl/abc',
            'socials'  => ['instagram' => 'https://instagram.com/arcanabrew', 'facebook' => 'https://facebook.com/', 'tiktok' => 'https://tiktok.com/@'],
        ]);

        $cafe = $this->jsonLd($this->get('/'), 'CafeOrCoffeeShop');

        $this->assertSame(url('/').'#cafe', $cafe['@id']);
        $this->assertSame('Arcana Brew', $cafe['name']);
        $this->assertSame('+523141234567', $cafe['telephone']);
        $this->assertSame(['@type' => 'PostalAddress', 'streetAddress' => 'Av. Principal 12, Manzanillo, Col.', 'addressCountry' => 'MX'], $cafe['address']);
        $this->assertSame('https://maps.app.goo.gl/abc', $cafe['hasMap']);
        $this->assertSame(['https://instagram.com/arcanabrew'], $cafe['sameAs'], 'placeholder profiles are left out');
        $this->assertSame('$25–$50', $cafe['priceRange']);
        $this->assertSame(asset('img/icons/icon-512.png'), $cafe['logo'], 'no logo uploaded: the icon');

        // Sections = categories; products whose presentaciones are all off are left out
        $sections = collect($cafe['hasMenu']['hasMenuSection']);
        $this->assertSame(['Cold brew latte', 'Latte', 'Clásicos'], $sections->pluck('name')->all());
        $items = $sections->flatMap(fn ($section) => $section['hasMenuItem']);
        $this->assertCount(8, $items);

        // One presentación: a single Offer
        $this->assertSame(['@type' => 'Offer', 'price' => '45.00', 'priceCurrency' => 'MXN', 'availability' => 'https://schema.org/InStock'],
            $items->firstWhere('name', 'Cold brew latte natural')['offers']);
        $this->assertSame('https://schema.org/OutOfStock', $items->firstWhere('name', 'Latte natural')['offers']['availability']);

        // Several: one named Offer each
        $this->assertSame([
            ['name' => 'Vaso frío', '@type' => 'Offer', 'price' => '30.00', 'priceCurrency' => 'MXN', 'availability' => 'https://schema.org/InStock'],
            ['name' => 'Vaso de papel caliente', '@type' => 'Offer', 'price' => '25.00', 'priceCurrency' => 'MXN', 'availability' => 'https://schema.org/InStock'],
        ], $items->firstWhere('name', 'Americano')['offers']);
        $this->assertStringNotContainsString('12.91', json_encode($cafe), 'costs never reach the page');

        // Only on the home page
        $this->get('/terminos')->assertDontSee('application/ld+json', false);
    }

    public function test_structured_data_geo_comes_from_the_maps_pin(): void
    {
        // No map link by default: no coordinates
        $this->assertArrayNotHasKey('geo', $this->jsonLd($this->get('/'), 'CafeOrCoffeeShop'));

        // A place URL: the pin (!3d!4d) wins over the map center (@)
        $this->settings()->save(['maps_url' => 'https://www.google.com/maps/place/Cafe/@19.10,-104.30,17z/data=!3m1!4b1!4m6!3m5!1s0x0:0x0!8m2!3d19.1042!4d-104.3391']);
        $this->assertSame(
            ['@type' => 'GeoCoordinates', 'latitude' => 19.1042, 'longitude' => -104.3391],
            $this->jsonLd($this->get('/'), 'CafeOrCoffeeShop')['geo'],
        );

        $this->assertSame(['@type' => 'GeoCoordinates', 'latitude' => 19.05, 'longitude' => -104.31],
            \App\Support\StructuredData::geo('https://www.google.com/maps/@19.05,-104.31,15z'), 'map center when there is no pin');

        // A short link carries no coordinates: no geo at all rather than a wrong one
        $this->settings()->save(['maps_url' => 'https://maps.app.goo.gl/abc']);
        $this->assertArrayNotHasKey('geo', $this->jsonLd($this->get('/'), 'CafeOrCoffeeShop'));
    }

    public function test_structured_data_menu_sections_follow_the_categories(): void
    {
        MenuItem::query()->update(['category' => null]);
        MenuItem::whereIn('name', ['Cold brew latte natural', 'Cold brew latte vainilla'])->update(['category' => 'Fríos']);
        MenuItem::where('name', 'Americano')->update(['category' => 'Calientes']);

        $sections = $this->jsonLd($this->get('/'), 'CafeOrCoffeeShop')['hasMenu']['hasMenuSection'];

        $this->assertSame(['Fríos', 'Otros', 'Calientes'], array_column($sections, 'name'), 'in menu order; no category = Otros');
        $this->assertSame(['Cold brew latte natural', 'Cold brew latte vainilla'], array_column($sections[0]['hasMenuItem'], 'name'));

        // No categories at all: items straight on the menu
        MenuItem::query()->update(['category' => null]);
        $this->assertCount(8, $this->jsonLd($this->get('/'), 'CafeOrCoffeeShop')['hasMenu']['hasMenuItem']);
    }

    public function test_structured_data_cannot_break_out_of_its_script_tag(): void
    {
        $this->settings()->save(['name' => '</script><script>alert(1)</script>']);

        $response = $this->get('/');
        $this->assertStringNotContainsString('</script><script>alert(1)', $response->getContent());
        $this->assertSame('</script><script>alert(1)</script>', $this->jsonLd($response, 'CafeOrCoffeeShop')['name']);
    }

    // --- Indexing, cookies, errors ------------------------------------------------------------

    public function test_admin_is_noindex(): void
    {
        $this->get('/admin/login')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $this->actingAs(User::factory()->create());
        $this->get('/admin/sitio')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/')->assertHeaderMissing('X-Robots-Tag');
    }

    public function test_public_pages_set_no_cookies(): void
    {
        foreach (['/', '/aviso-de-privacidad', '/terminos', '/robots.txt', '/sitemap_index.xml', '/sitemap.xml', '/llms.txt', '/site.webmanifest', '/admin/app.webmanifest'] as $url) {
            $response = $this->get($url)->assertOk();
            $this->assertSame([], $response->headers->getCookies(), "{$url} sets no cookies");
        }

        // The admin still has its session cookie
        $this->assertNotEmpty($this->get('/admin/login')->headers->getCookies());
    }

    public function test_missing_pages_get_a_branded_spanish_404(): void
    {
        $this->get('/no-existe')
            ->assertNotFound()
            ->assertSee('<title>Página no encontrada · Arcana Brew</title>', false)
            ->assertSee('<h1>Página no encontrada</h1>', false)
            ->assertSee('<meta name="robots" content="noindex">', false)
            ->assertDontSee('rel="canonical"', false)
            ->assertSee('href="'.url('/').'" class="btn">Ir al menú</a>', false)
            ->assertSee('href="'.url('/').'#menu"', false);
    }

    // --- Legal pages ------------------------------------------------------------------------

    public function test_privacy_notice_fills_in_the_business_data(): void
    {
        $this->settings()->save(['address' => 'Av. Principal 12, Manzanillo, Col.']);

        $this->get('/aviso-de-privacidad')->assertOk()
            ->assertSee('<title>Aviso de privacidad · Arcana Brew</title>', false)
            ->assertSee('<link rel="canonical" href="'.url('/aviso-de-privacidad').'">', false)
            ->assertSee('<h1>Aviso de privacidad</h1>', false)
            ->assertSee('<strong>Arcana Brew</strong>, con domicilio en Av. Principal 12, Manzanillo, Col.', false)
            ->assertSee('Tarjeta de lealtad')
            ->assertSee('<strong><a href="mailto:inmobiliariaochoa@hotmail.com">inmobiliariaochoa@hotmail.com</a></strong>', false)
            ->assertSee('<a href="'.url('/').'">'.url('/').'</a> (Arcana Brew)', false)
            ->assertDontSee('{empresa}')
            ->assertDontSee('{correo}');
    }

    public function test_terms_page_and_footer_links(): void
    {
        $this->get('/terminos')->assertOk()
            ->assertSee('<h1>Términos y condiciones</h1>', false)
            ->assertSee('operado por <strong>Arcana Brew</strong>', false)
            ->assertSee('<a href="/aviso-de-privacidad">aviso de privacidad</a>', false);

        foreach (['/', '/terminos', '/aviso-de-privacidad'] as $url) {
            $this->get($url)
                ->assertSee('<a href="'.route('privacy').'">Aviso de privacidad</a>', false)
                ->assertSee('<a href="'.route('terms').'">Términos y condiciones</a>', false);
        }
    }

    public function test_legal_text_from_the_admin_is_escaped(): void
    {
        $this->settings()->save([
            'legal_name'   => 'Café <b>Luna</b>',
            'privacy_text' => "## Hola {empresa}\n\n<script>alert(1)</script>\n\n[clic](javascript:alert(1))",
        ]);

        $this->get('/aviso-de-privacidad')
            ->assertSee('<h2>Hola Café &lt;b&gt;Luna&lt;/b&gt;</h2>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('javascript:alert', false);
    }
}
