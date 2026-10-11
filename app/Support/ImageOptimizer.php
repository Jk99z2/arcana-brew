<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Shrinks admin uploads before they're published: fixes phone rotation,
 * scales down to fit $maxSize, and re-encodes as WebP (keeps transparency)
 * or, for images other sites must read (link previews), as JPEG.
 * Anything GD can't handle is stored unchanged, so an upload never fails here.
 *
 * Two normalized variants: the logo (storeLogo, fixed height) and the favicon
 * (storeFavicon, a square PNG set for browsers, Google, iOS and Android).
 */
class ImageOptimizer
{
    public const QUALITY = 82;

    /**
     * Above this many pixels the original is kept as is. GD needs ~4 bytes per pixel,
     * so 50 MP (common phone sensors) is ~200 MB, within memory_limit=512M (Dockerfile).
     * Running out of memory is fatal, not catchable, so this check must stay.
     */
    private const MAX_PIXELS = 50_000_000;

    /** Logo: 192 px tall = 4x the 48 px header logo; very wide logos are capped */
    public const LOGO_HEIGHT = 192;

    public const LOGO_MAX_WIDTH = 768;

    /** Favicon sizes generated next to the 512 px master (see CafeSettings::faviconVariant) */
    public const FAVICON_SIZES = [32, 96, 180, 192];

    public const FAVICON_MASTER = 512;

    /**
     * Store $file on the "public" disk under cafe/ and return its disk path.
     *
     * @param  'webp'|'jpeg'  $format
     */
    public static function store(UploadedFile $file, int $maxSize, string $format = 'webp'): string
    {
        return self::storeBox($file, $maxSize, $maxSize, $format);
    }

    /** Logo normalized to LOGO_HEIGHT px tall (never upscaled), at most LOGO_MAX_WIDTH wide, as WebP. */
    public static function storeLogo(UploadedFile $file): string
    {
        return self::storeBox($file, self::LOGO_MAX_WIDTH, self::LOGO_HEIGHT, 'webp');
    }

    /**
     * Favicon set from one image (PNG, JPG or WebP, at least 512×512; validated in the form).
     * The image is fitted into a transparent 512×512 square (padded, never cropped) and saved
     * as PNG, plus 32, 96, 192 and an opaque 180 (iOS shows transparency as black) on $background.
     * Returns the master path; the other sizes are CafeSettings::faviconVariant($master, $size).
     */
    public static function storeFavicon(UploadedFile $file, string $background): string
    {
        $path = $file->getRealPath();
        $info = @getimagesize($path);
        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
            || $info[0] * $info[1] > self::MAX_PIXELS
            || ! ($image = @imagecreatefromstring(file_get_contents($path)))) {
            throw new RuntimeException('El ícono debe ser una imagen PNG, JPG o WebP.');
        }
        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }
        $image = self::orient(self::fit($image, self::FAVICON_MASTER), $path, $info[2]);

        // Center on a transparent square
        $size = self::FAVICON_MASTER;
        $master = self::canvas($size, $size);
        imagecopy($master, $image, intdiv($size - imagesx($image), 2), intdiv($size - imagesy($image), 2), 0, 0, imagesx($image), imagesy($image));
        imagedestroy($image);

        $base = CafeSettings::UPLOAD_DIR.'/'.Str::random(40).'.png';
        self::putPng($base, $master);
        foreach (self::FAVICON_SIZES as $px) {
            $icon = self::canvas($px, $px);
            imagecopyresampled($icon, $master, 0, 0, 0, 0, $px, $px, $size, $size);
            if ($px === 180) {
                $icon = self::flatten($icon, $background);
            }
            self::putPng(CafeSettings::faviconVariant($base, $px), $icon);
        }
        imagedestroy($master);

        return $base;
    }

    private static function storeBox(UploadedFile $file, int $maxWidth, int $maxHeight, string $format): string
    {
        try {
            $bytes = self::convert($file->getRealPath(), $maxWidth, $maxHeight, $format);
        } catch (Throwable $e) {
            report($e);
            $bytes = null;
        }

        if ($bytes === null) {
            $path = $file->store(CafeSettings::UPLOAD_DIR, 'public');
        } else {
            $path = CafeSettings::UPLOAD_DIR.'/'.Str::random(40).($format === 'jpeg' ? '.jpg' : '.webp');
            if (! Storage::disk('public')->put($path, $bytes, 'public')) {
                $path = false;
            }
        }

        // The disk doesn't throw on failure; never save a reference to a file that isn't there
        if (! $path) {
            throw new RuntimeException('No se pudo guardar la imagen en '.Storage::disk('public')->path(CafeSettings::UPLOAD_DIR).' (¿permisos?).');
        }

        return $path;
    }

    /** Encoded bytes, or null when the file should be kept as is. */
    private static function convert(string $path, int $maxWidth, int $maxHeight, string $format): ?string
    {
        if (! function_exists($format === 'jpeg' ? 'imagejpeg' : 'imagewebp')) {
            return null;
        }

        $info = @getimagesize($path);
        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            return null;
        }
        [$width, $height] = $info;
        if ($width * $height > self::MAX_PIXELS) {
            return null;
        }

        $image = @imagecreatefromstring(file_get_contents($path));
        if (! $image) {
            return null;
        }
        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        // Scale first so rotating works on the small copy
        // EXIF 5-8 swap width and height: fit the box as the image will be displayed
        $exifSideways = $info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')
            && (int) (@exif_read_data($path)['Orientation'] ?? 1) >= 5;
        $image = $exifSideways ? self::fit($image, $maxHeight, $maxWidth) : self::fit($image, $maxWidth, $maxHeight);
        $image = self::orient($image, $path, $info[2]);

        ob_start();
        if ($format === 'jpeg') {
            $image = self::flatten($image);
            $ok = imagejpeg($image, null, 85);
        } else {
            imagealphablending($image, false);
            imagesavealpha($image, true);
            $ok = imagewebp($image, null, self::QUALITY);
        }
        $bytes = ob_get_clean();
        imagedestroy($image);

        if (! $ok || $bytes === '') {
            return null;
        }

        // Keep the original when re-encoding doesn't help (e.g. an already small WebP),
        // unless it's in the wrong format for this use
        $sameFormat = $info[2] === ($format === 'jpeg' ? IMAGETYPE_JPEG : IMAGETYPE_WEBP);
        $helps = strlen($bytes) < filesize($path) || $width > $maxWidth || $height > $maxHeight;

        return $helps || ($format === 'jpeg' && ! $sameFormat) ? $bytes : null;
    }

    /** Apply the EXIF orientation phones store instead of rotating the pixels. */
    private static function orient(\GdImage $image, string $path, int $type): \GdImage
    {
        if ($type !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return $image;
        }

        $orientation = (int) (@exif_read_data($path)['Orientation'] ?? 1);

        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };

        if ($rotated !== $image) {
            imagedestroy($image);
        }

        return $rotated;
    }

    /** Put the image on an opaque background (JPEG has no transparency; iOS icons show it as black). */
    private static function flatten(\GdImage $image, string $hex = '#FFFFFF'): \GdImage
    {
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');
        $flat = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagefill($flat, 0, 0, imagecolorallocate($flat, $r, $g, $b));
        imagecopy($flat, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
        imagedestroy($image);

        return $flat;
    }

    private static function canvas(int $width, int $height): \GdImage
    {
        $canvas = imagecreatetruecolor($width, $height);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imagealphablending($canvas, true);

        return $canvas;
    }

    private static function putPng(string $path, \GdImage $image): void
    {
        imagealphablending($image, false);
        imagesavealpha($image, true);
        ob_start();
        imagepng($image, null, 9);
        $bytes = ob_get_clean();

        if (! Storage::disk('public')->put($path, $bytes, 'public')) {
            throw new RuntimeException('No se pudo guardar el ícono en '.Storage::disk('public')->path(CafeSettings::UPLOAD_DIR).' (¿permisos?).');
        }
    }

    /** Scale down to fit within $maxWidth × $maxHeight (never scales up). */
    private static function fit(\GdImage $image, int $maxWidth, ?int $maxHeight = null): \GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $ratio = min($maxWidth / $width, ($maxHeight ?? $maxWidth) / $height);

        if ($ratio >= 1) {
            return $image;
        }

        $scaled = imagescale($image, max(1, (int) round($width * $ratio)), max(1, (int) round($height * $ratio)), IMG_BICUBIC);
        imagedestroy($image);

        return $scaled;
    }
}
