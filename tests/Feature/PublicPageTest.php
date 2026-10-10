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
