<?php

namespace Tests\Feature;

use App\Support\ImageOptimizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImageOptimizerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    private function file(string $bytes, string $name): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'img');
        file_put_contents($path, $bytes);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function jpeg(int $w, int $h): string
    {
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, imagecolorallocate($im, 200, 140, 90));
        // Dark marker in the top-left corner to check rotation
        imagefilledrectangle($im, 0, 0, intdiv($w, 4), intdiv($h, 6), imagecolorallocate($im, 0, 0, 0));
        // Noise so the JPEG is big, like a real photo
        for ($i = 0; $i < 4000; $i++) {
            imagesetpixel($im, random_int(0, $w - 1), random_int(0, $h - 1), imagecolorallocate($im, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
        }
        ob_start();
        imagejpeg($im, null, 95);

        return ob_get_clean();
    }

    /** Insert an EXIF APP1 segment with the given Orientation right after SOI. */
    private function withOrientation(string $jpeg, int $orientation): string
    {
        $tiff = 'II*'."\0".pack('V', 8).pack('v', 1).pack('vvVvv', 0x0112, 3, 1, $orientation, 0).pack('V', 0);
        $payload = "Exif\0\0".$tiff;

        return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($payload) + 2).$payload.substr($jpeg, 2);
    }

    private function stored(string $path): array
    {
        $abs = Storage::disk('public')->path($path);

        return [getimagesize($abs), $abs];
    }

    public function test_big_photo_is_scaled_and_converted_to_webp(): void
    {
        $path = ImageOptimizer::store($this->file($this->jpeg(2400, 1800), 'foto.jpg'), 800);

        $this->assertStringStartsWith('cafe/', $path);
        $this->assertStringEndsWith('.webp', $path);
        [$info] = $this->stored($path);
        $this->assertSame([800, 600, 'image/webp'], [$info[0], $info[1], $info['mime']]);
    }

    public function test_phone_rotation_is_applied(): void
    {
        $bytes = $this->withOrientation($this->jpeg(1600, 1200), 6); // "rotate 90° clockwise to display"
        $path = ImageOptimizer::store($this->file($bytes, 'phone.jpg'), 800);

        [$info, $abs] = $this->stored($path);
        $this->assertSame([600, 800], [$info[0], $info[1]], 'landscape pixels shown as portrait');

        $im = imagecreatefromwebp($abs);
        $topRight = imagecolorat($im, imagesx($im) - 5, 5) & 0xFF;
        $topLeft = imagecolorat($im, 5, 5) & 0xFF;
        $this->assertLessThan(40, $topRight, 'marker moved from top-left to top-right');
        $this->assertGreaterThan(40, $topLeft);
    }

    public function test_transparency_is_kept(): void
    {
        $im = imagecreatetruecolor(1200, 1200);
        imagealphablending($im, false);
        imagesavealpha($im, true);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
        imagefilledellipse($im, 600, 600, 800, 800, imagecolorallocate($im, 38, 68, 41));
        ob_start();
        imagepng($im);

        $path = ImageOptimizer::store($this->file(ob_get_clean(), 'logo.png'), 600);

        [$info, $abs] = $this->stored($path);
        $this->assertSame([600, 600], [$info[0], $info[1]]);
        $this->assertSame(127, (imagecolorat(imagecreatefromwebp($abs), 0, 0) >> 24) & 0x7F, 'corner stays transparent');
    }

    public function test_small_images_are_never_upscaled(): void
    {
        $path = ImageOptimizer::store($this->file($this->jpeg(400, 300), 'small.jpg'), 800);

        [$info] = $this->stored($path);
        $this->assertSame([400, 300], [$info[0], $info[1]]);
    }

    public function test_share_images_are_jpeg_with_transparency_on_white(): void
    {
        $im = imagecreatetruecolor(1600, 900);
        imagealphablending($im, false);
        imagesavealpha($im, true);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
        ob_start();
        imagewebp($im);   // small, transparent WebP: must still become a JPEG

        $path = ImageOptimizer::store($this->file(ob_get_clean(), 'share.webp'), 1200, 'jpeg');

        [$info, $abs] = $this->stored($path);
        $this->assertStringEndsWith('.jpg', $path);
        $this->assertSame([1200, 675, 'image/jpeg'], [$info[0], $info[1], $info['mime']]);
        $this->assertSame(0xFFFFFF, imagecolorat(imagecreatefromjpeg($abs), 5, 5) & 0xFFFFFF, 'transparent became white');
    }

    public function test_huge_images_are_stored_unchanged_without_decoding(): void
    {
        // PNG header claiming 10000x10000 (100 MP) with no real pixel data: decoding it would
        // need ~400 MB, so the optimizer must decide from the header alone.
        $ihdr = pack('NNCCCCC', 10000, 10000, 8, 2, 0, 0, 0);
        $png = "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.$ihdr.pack('N', crc32('IHDR'.$ihdr));

        $path = ImageOptimizer::store($this->file($png, 'huge.png'), 1600);

        $this->assertStringEndsWith('.png', $path);
        $this->assertSame($png, Storage::disk('public')->get($path));
    }

    public function test_non_images_are_stored_unchanged(): void
    {
        $path = ImageOptimizer::store($this->file('not an image', 'fake.jpg'), 800);

        $this->assertSame('not an image', Storage::disk('public')->get($path));
    }
}
