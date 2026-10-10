<?php

namespace Tests\Feature;

use App\Support\CafeSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CafeSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function settings(): CafeSettings
    {
        return new CafeSettings;
    }

    public function test_defaults_come_from_config(): void
    {
        $s = $this->settings()->all();

        $this->assertSame('Arcana Brew', $s['name']);
        $this->assertSame('523141234567', $s['whatsapp']);
        $this->assertSame('img/hero-dog.jpg', $s['hero_image']);
        $this->assertNull($s['favicon']);
        $this->assertSame('#264429', $s['colors']['verde']);
        $this->assertCount(count(CafeSettings::COLORS), $s['colors']);
    }

    public function test_save_merges_over_defaults_and_keeps_other_keys(): void
    {
        $this->settings()->save(['name' => 'Luna', 'colors' => ['verde' => '#AA0000']]);
        $this->settings()->save(['tagline' => 'Nuevo lema']);

        $s = $this->settings()->all();
        $this->assertSame('Luna', $s['name']);
        $this->assertSame('Nuevo lema', $s['tagline']);
        $this->assertSame('#AA0000', $s['colors']['verde']);
        $this->assertSame('#F2E4C2', $s['colors']['crema'], 'unsaved colors keep their default');
    }

    public function test_unknown_keys_are_ignored(): void
    {
        $this->settings()->save(['name' => 'Luna', 'evil' => 'x']);

        $this->assertArrayNotHasKey('evil', $this->settings()->formState());
    }

    public function test_invalid_colors_never_reach_the_page(): void
    {
        // Simulates a bad value written straight to the database
        $this->settings()->save(['colors' => ['verde' => 'red;}body{display:none']]);

        $this->assertSame('#264429', $this->settings()->all()['colors']['verde']);
        $this->get('/')->assertDontSee('display:none', false);
    }

    public function test_uploaded_paths_resolve_to_storage_and_urls_pass_through(): void
    {
        $this->settings()->save(['hero_image' => 'cafe/hero.webp', 'logo' => 'cafe/logo.webp']);
        $s = $this->settings()->all();
        $this->assertSame('storage/cafe/hero.webp', $s['hero_image']);
        $this->assertSame('storage/cafe/logo.webp', $s['logo']);

        // Live preview of an unsaved upload uses a full temporary URL
        $state = $this->settings()->formState();
        $state['hero_image'] = 'http://localhost/livewire/preview-file/x.jpg';
        $this->assertSame('http://localhost/livewire/preview-file/x.jpg', $this->settings()->resolve($state, [])['hero_image']);
    }

    public function test_clearing_the_hero_image_falls_back_to_the_dog(): void
    {
        $this->settings()->save(['hero_image' => 'cafe/hero.webp']);
        $this->settings()->save(['hero_image' => null]);

        $this->assertSame('img/hero-dog.jpg', $this->settings()->all()['hero_image']);
    }
}
