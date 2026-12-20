<?php

namespace Tests\Feature;

use App\Models\MenuItem;
use App\Models\MenuItemVariant;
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
            ->assertSeeInOrder(['Cold brew latte natural', 'Cold brew latte caramelo', 'Latte natural', 'Americano pintado'])
            ->assertSee('$45')
            ->assertSee('Café, siempre<br>', false)
            ->assertSeeInOrder(['Café de especialidad', 'Ingredientes de calidad', 'Hecho con pasión'])
            ->assertSee('Nos vemos<br>', false)
            ->assertDontSee('Vista previa · sin guardar');

        $this->assertSame(10, MenuItem::count());
        $this->assertSame(15, MenuItemVariant::count());
    }

    public function test_each_presentation_has_its_own_price_and_buttons(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $card = substr($html, strpos($html, 'data-name="Latte caramelo"'));
        $card = substr($card, 0, strpos($card, '</article>'));
        $vaso = MenuItemVariant::where('container', 'vaso')->whereHas('menuItem', fn ($q) => $q->where('name', 'Latte caramelo'))->sole();

        $this->assertStringContainsString('data-id="'.$vaso->id.'"', $card);
        $this->assertStringContainsString('data-name="Latte caramelo · Vaso frío"', $card);
        $this->assertStringContainsString('data-price="45"', $card);
        $this->assertStringContainsString('<span class="variant__label">Vaso frío</span>', $card);
        $this->assertSame(1, substr_count($card, 'data-plus aria-label'), 'the hot paper cup is off, so only the cold cup');

        $this->assertStringContainsString('<span class="variant__label">Botella fría</span>', $html);
        $this->assertSame(8, substr_count($html, 'data-plus aria-label'), '3 bottles + 5 cups are on');
        $this->assertStringContainsString(".menu-card:not(.is-soldout) .variant", $html, 'cart script works per presentación');
    }

    public function test_presentations_turned_off_and_products_without_any_are_not_shown(): void
    {
        $this->get('/')
            ->assertDontSee('Vaso de papel')
            ->assertDontSee('Capuchino')          // all its presentaciones are off
            ->assertDontSee('Café con leche');

        MenuItemVariant::where('container', 'vaso_papel')->whereHas('menuItem', fn ($q) => $q->where('name', 'Capuchino'))->update(['available' => true]);

        $this->get('/')->assertSee('Capuchino')->assertSee('Vaso de papel caliente');
    }

    public function test_costs_never_reach_the_public_page(): void
    {
        MenuItemVariant::query()->update(['cost' => 12.34]);

        $this->get('/')->assertOk()->assertDontSee('12.34');
        $this->get('/llms.txt')->assertOk()->assertDontSee('12.34');
    }

    public function test_a_presentation_photo_is_shown_on_its_row(): void
    {
        MenuItemVariant::where('container', 'pet')->whereHas('menuItem', fn ($q) => $q->where('name', 'Cold brew latte natural'))
            ->update(['image' => 'cafe/botella.webp']);

        $this->get('/')->assertSee('<img class="variant__img" src="'.asset('storage/cafe/botella.webp').'" alt="Cold brew latte natural · Botella fría"', false);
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
        MenuItem::where('name', 'Latte natural')->update(['available' => false]);

        $html = $this->get('/')->getContent();

        $this->assertMatchesRegularExpression('/<article class="menu-card tone-sage\s+is-soldout\s*"\s+data-id="\d+"\s+data-name="Latte natural"/', $html);
        $latte = substr($html, strpos($html, 'data-name="Latte natural"'), 3000);
        $latte = substr($latte, 0, strpos($latte, '</article>'));
        $this->assertStringContainsString('Agotado', $latte);
        $this->assertStringContainsString('Vaso frío', $latte, 'its presentaciones and prices are still listed');
        $this->assertStringNotContainsString('data-plus', $latte);
        $this->assertSame(7, substr_count($html, 'data-plus aria-label'), 'only available products get + buttons');
        $this->assertStringContainsString(".menu-card:not(.is-soldout)", $html, 'cart script skips sold-out cards');
    }

    public function test_menu_is_grouped_by_category_in_drag_order(): void
    {
        $this->get('/')
            ->assertSeeInOrder(['<h3 class="menu-category">Cold brew latte</h3>', 'Cold brew latte natural', 'Cold brew latte caramelo',
                '<h3 class="menu-category">Latte</h3>', 'Latte natural', 'Latte caramelo',
                '<h3 class="menu-category">Clásicos</h3>', 'Americano', 'Americano pintado'], false);

        // Moving a classic first puts its category first
        MenuItem::where('name', 'Americano')->update(['sort' => 0]);
        $this->get('/')->assertSeeInOrder(['>Clásicos<', '>Cold brew latte<'], false);

        // No categories: flat menu
        MenuItem::query()->update(['category' => null]);
        $this->get('/')->assertDontSee('class="menu-category"', false);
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
        MenuItem::create(['name' => 'Galleta', 'tone' => 'crema'])->variants()->create(['container' => 'vaso', 'price' => 25.5]);
        MenuItem::create(['name' => 'Pan', 'tone' => 'crema'])->variants()->create(['container' => 'vaso', 'price' => 30]);

        $this->get('/')->assertSee('$25.50')->assertSee('$30<', false);
    }

    public function test_whatsapp_number_and_name_reach_the_cart_script(): void
    {
        app(CafeSettings::class)->save(['whatsapp' => '521234567890', 'name' => 'Luna']);

        $this->get('/')->assertSee('"whatsapp":"521234567890"', false)->assertSee('"name":"Luna"', false);
    }
}
