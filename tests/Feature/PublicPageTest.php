<?php

namespace Tests\Feature;

use App\Models\MenuItem;
use App\Support\CafeSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_shows_the_default_content_and_seeded_menu(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('<title>Arcana Brew · Café de especialidad</title>', false)
            ->assertSee('Buen café,<br>', false)
            ->assertSee('img/hero-dog.jpg')
            ->assertSee('ARCANA<br>BREW', false)
            ->assertSee('--verde: #264429;', false)
            ->assertSeeInOrder(['Espresso', 'Americano', 'Latte', 'Café en grano'])
            ->assertSee('$220')
            ->assertSee('Café, siempre<br>', false)
            ->assertSeeInOrder(['Café de especialidad', 'Ingredientes de calidad', 'Hecho con pasión'])
            ->assertSee('Nos vemos<br>', false)
            ->assertDontSee('Vista previa · sin guardar');

        $this->assertSame(8, MenuItem::count());
    }

    public function test_saved_settings_appear_and_user_text_is_escaped(): void
    {
        app(CafeSettings::class)->save([
            'name'       => 'Luna Café',
            'site_title' => 'Luna <script>alert(1)</script>',
            'hero_title' => "Línea uno\nLínea <b>dos</b>",
            'socials'    => ['instagram' => 'https://instagram.com/luna', 'facebook' => '', 'tiktok' => ''],
        ]);

        $this->get('/')
            ->assertOk()
            ->assertSee('LUNA<br>CAFÉ', false)
            ->assertSee('Luna &lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('Línea uno<br>', false)
            ->assertSee('Línea &lt;b&gt;dos&lt;/b&gt;', false)
            ->assertSee('aria-label="Instagram"', false)
            ->assertDontSee('aria-label="Facebook"', false)
            ->assertDontSee('aria-label="TikTok"', false);
    }

    public function test_section_texts_are_editable_escaped_and_hidden_when_empty(): void
    {
        app(CafeSettings::class)->save([
            'menu_eyebrow' => '',
            'menu_title'   => "Pan y café\n<i>todo el día</i>",
            'menu_text'    => 'Horneado cada mañana.',
            'perk_1'       => 'Pan de masa madre',
            'perk_2'       => '',
            'perk_3'       => 'Leche de avena',
            'sticker'      => '',
        ]);

        $html = $this->get('/')->assertOk()
            ->assertSee('Pan y café<br>', false)
            ->assertSee('&lt;i&gt;todo el día&lt;/i&gt;', false)
            ->assertSee('Horneado cada mañana.')
            ->assertSeeInOrder(['Pan de masa madre', 'Leche de avena'])
            ->assertDontSee('Ingredientes de calidad')
            ->assertDontSee('class="sticker"', false)
            ->assertDontSee('Nuestro menú')
            ->getContent();

        $this->assertSame(2, substr_count($html, 'class="perk"'), 'empty perk is not rendered');
    }

    public function test_sold_out_products_are_shown_but_cannot_be_ordered(): void
    {
        MenuItem::where('name', 'Latte')->update(['available' => false]);

        $html = $this->get('/')->getContent();

        $this->assertMatchesRegularExpression('/<article class="menu-card tone-tan\s+is-soldout\s*"\s+data-id="\d+"\s+data-name="Latte"/', $html);
        $latte = substr($html, strpos($html, 'data-name="Latte"'), 1500);
        $this->assertStringContainsString('Agotado', $latte);
        $this->assertStringNotContainsString('data-plus', substr($latte, 0, strpos($latte, '</article>')));
        $this->assertSame(7, substr_count($html, 'data-plus aria-label'), 'only available products get + buttons');
        $this->assertStringContainsString(".menu-card:not(.is-soldout)", $html, 'cart script skips sold-out cards');
    }

    public function test_menu_is_grouped_by_category_in_drag_order(): void
    {
        $this->get('/')->assertDontSee('class="menu-category"', false);   // no categories: flat menu as before

        MenuItem::whereIn('name', ['Espresso', 'Americano', 'Latte', 'Cappuccino', 'Café con leche'])->update(['category' => 'Calientes']);
        MenuItem::whereIn('name', ['Cold Brew', 'Matcha Latte'])->update(['category' => 'Fríos']);
        // "Café en grano" has no category

        $this->get('/')
            ->assertSeeInOrder(['<h3 class="menu-category">Calientes</h3>', 'Espresso', 'Café con leche',
                '<h3 class="menu-category">Fríos</h3>', 'Cold Brew', 'Matcha Latte', 'Café en grano'], false);

        // Moving a cold drink first puts its category first
        MenuItem::where('name', 'Cold Brew')->update(['sort' => 0]);
        $this->get('/')->assertSeeInOrder(['>Fríos<', '>Calientes<'], false);
    }

    public function test_link_preview_tags(): void
    {
        $this->get('/')
            ->assertSee('<meta property="og:title" content="Arcana Brew · Café de especialidad">', false)
            ->assertSee('<meta property="og:image" content="'.asset('img/hero-dog.jpg').'">', false)
            ->assertSee('<meta name="twitter:card" content="summary_large_image">', false);

        app(CafeSettings::class)->save(['share_image' => 'cafe/compartir.jpg', 'about' => 'Café "rico" & <bueno>']);

        $this->get('/')
            ->assertSee('<meta property="og:image" content="'.asset('storage/cafe/compartir.jpg').'">', false)
            ->assertSee('content="Café &quot;rico&quot; &amp; &lt;bueno&gt;"', false);
    }

    public function test_hours_and_map_link_in_footer(): void
    {
        $this->get('/')->assertDontSee('class="hours"', false)->assertDontSee('class="address__map"', false);

        app(CafeSettings::class)->save([
            'hours'    => "Lun–Vie: 7:00 – 20:00\nDomingo: <cerrado>",
            'maps_url' => 'https://maps.app.goo.gl/abc',
        ]);

        $this->get('/')
            ->assertSee('Lun–Vie: 7:00 – 20:00<br>', false)
            ->assertSee('Domingo: &lt;cerrado&gt;', false)
            ->assertSee('href="https://maps.app.goo.gl/abc" target="_blank" rel="noopener" class="address__map"', false);
    }

    public function test_prices_keep_cents_only_when_needed(): void
    {
        MenuItem::query()->delete();
        MenuItem::create(['name' => 'Galleta', 'price' => 25.5, 'tone' => 'crema']);
        MenuItem::create(['name' => 'Pan', 'price' => 30, 'tone' => 'crema']);

        $this->get('/')->assertSee('$25.50')->assertSee('$30<', false);
    }

    public function test_whatsapp_number_and_name_reach_the_cart_script(): void
    {
        app(CafeSettings::class)->save(['whatsapp' => '521234567890', 'name' => 'Luna']);

        $this->get('/')->assertSee('"whatsapp":"521234567890"', false)->assertSee('"name":"Luna"', false);
    }
}
