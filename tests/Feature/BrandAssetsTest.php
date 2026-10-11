<?php

namespace Tests\Feature;

use App\Filament\Pages\ManageSite;
use App\Models\Revision;
use App\Models\User;
use App\Support\CafeSettings;
use App\Support\History;
use App\Support\ImageOptimizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Normalized favicon set and logo (ImageOptimizer::storeFavicon / storeLogo). */
class BrandAssetsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
    }

    private function png(int $width, int $height, bool $transparent = false): UploadedFile
    {
        $im = imagecreatetruecolor($width, $height);
        imagealphablending($im, false);
        imagesavealpha($im, true);
        imagefill($im, 0, 0, $transparent ? imagecolorallocatealpha($im, 0, 0, 0, 127) : imagecolorallocate($im, 38, 68, 41));
        imagefilledellipse($im, intdiv($width, 2), intdiv($height, 2), intdiv($width, 2), intdiv($height, 2), imagecolorallocate($im, 200, 140, 90));
        $path = tempnam(sys_get_temp_dir(), 'png');
        imagepng($im, $path);

        return new UploadedFile($path, 'image.png', 'image/png', null, true);
    }

    private function imageInfo(string $path): array
    {
        $info = getimagesize(Storage::disk('public')->path($path));

        return [$info[0], $info[1], $info['mime']];
    }

    private function alphaAt(string $path, int $x, int $y): int
    {
        return (imagecolorat(imagecreatefrompng(Storage::disk('public')->path($path)), $x, $y) >> 24) & 0x7F;
    }

    // --- Favicon --------------------------------------------------------------------------

    public function test_favicon_set_is_generated_from_one_image(): void
    {
        $master = ImageOptimizer::storeFavicon($this->png(1024, 1024), '#F2E4C2');

        $this->assertStringStartsWith('cafe/', $master);
        $this->assertSame([512, 512, 'image/png'], $this->imageInfo($master));
        foreach ([32, 96, 180, 192] as $px) {
            $this->assertSame([$px, $px, 'image/png'], $this->imageInfo(CafeSettings::faviconVariant($master, $px)), "{$px} px");
        }
    }

    public function test_non_square_favicons_are_padded_not_cropped_and_the_ios_icon_is_opaque(): void
    {
        // Wide and transparent: fitted into the square with transparent bands above and below
        $master = ImageOptimizer::storeFavicon($this->png(1200, 600, transparent: true), '#F2E4C2');

        $this->assertSame([512, 512, 'image/png'], $this->imageInfo($master));
        $this->assertSame(127, $this->alphaAt($master, 256, 5), 'padding above is transparent');
        $this->assertSame(0, $this->alphaAt($master, 256, 256), 'center keeps the image');

        // iOS shows transparency as black: the 180 px icon sits on the cream background
        $apple = imagecreatefrompng(Storage::disk('public')->path(CafeSettings::faviconVariant($master, 180)));
        $this->assertSame(0xF2E4C2, imagecolorat($apple, 2, 2) & 0xFFFFFF);
        $this->assertSame(0, (imagecolorat($apple, 2, 2) >> 24) & 0x7F);
    }

    public function test_favicon_upload_from_the_admin_replaces_the_default_icons(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(ManageSite::class)
            ->fillForm(['favicon' => UploadedFile::fake()->image('icono.png', 600, 600)])
            ->call('save')
            ->assertHasNoFormErrors();

        $master = (new CafeSettings)->formState()['favicon'];
        $this->assertSame([512, 512, 'image/png'], $this->imageInfo($master));

        $this->get('/')
            ->assertSee('<link rel="icon" href="'.asset('storage/'.CafeSettings::faviconVariant($master, 32)).'" sizes="32x32" type="image/png">', false)
            ->assertSee('<link rel="apple-touch-icon" href="'.asset('storage/'.CafeSettings::faviconVariant($master, 180)).'">', false)
            ->assertDontSee('img/icons/icon-32.png', false);
        $this->get('/site.webmanifest')->assertJsonPath('icons.1.src', asset('storage/'.$master));
    }

    public function test_favicons_smaller_than_512_are_rejected(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(ManageSite::class)
            ->fillForm(['favicon' => UploadedFile::fake()->image('icono.png', 300, 300)])
            ->call('save')
            ->assertHasFormErrors(['favicon'])
            ->assertSee('El ícono debe medir al menos 512 × 512 píxeles.');

        $this->assertNull((new CafeSettings)->formState()['favicon']);
    }

    public function test_a_replaced_favicon_set_is_kept_for_undo(): void
    {
        $settings = new CafeSettings;
        $first = ImageOptimizer::storeFavicon($this->png(600, 600), '#F2E4C2');
        $settings->save(['favicon' => $first]);
        $second = ImageOptimizer::storeFavicon($this->png(600, 600), '#F2E4C2');
        $settings->save(['favicon' => $second]);

        // Every size of the first set survives the cleanup: the history still points at it
        foreach ([null, 32, 96, 180, 192] as $px) {
            Storage::disk('public')->assertExists($px ? CafeSettings::faviconVariant($first, $px) : $first);
        }

        History::undo(Revision::latest('id')->first());
        $this->assertSame($first, (new CafeSettings)->formState()['favicon']);
    }

    // --- Logo -----------------------------------------------------------------------------

    public function test_logo_is_normalized_to_192_px_tall_webp(): void
    {
        $this->assertSame([768, 192, 'image/webp'], $this->imageInfo(ImageOptimizer::storeLogo($this->png(1200, 300))));
        $this->assertSame([400, 192, 'image/webp'], $this->imageInfo(ImageOptimizer::storeLogo($this->png(500, 240))));
    }

    public function test_very_wide_logos_are_capped_and_small_ones_never_upscaled(): void
    {
        $this->assertSame([768, 154], array_slice($this->imageInfo(ImageOptimizer::storeLogo($this->png(2000, 400))), 0, 2), '960×192 would be too wide');
        $this->assertSame([100, 80], array_slice($this->imageInfo(ImageOptimizer::storeLogo($this->png(100, 80))), 0, 2));
    }

    public function test_logo_upload_from_the_admin_renders_with_width_and_height(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(ManageSite::class)
            ->fillForm(['logo' => UploadedFile::fake()->image('logo.png', 1200, 300)])
            ->call('save')
            ->assertHasNoFormErrors();

        $logo = (new CafeSettings)->formState()['logo'];
        $this->assertSame([768, 192, 'image/webp'], $this->imageInfo($logo));

        // 48 px header logo and 40 px footer logo keep the 4:1 ratio; no inline styles
        $this->get('/')
            ->assertSee('<img src="'.asset('storage/'.$logo).'" alt="Arcana Brew"', false)
            ->assertSee('width="192" height="48"', false)
            ->assertSee('width="160" height="40"', false)
            ->assertDontSee('style="height:40px"', false);
    }
}
