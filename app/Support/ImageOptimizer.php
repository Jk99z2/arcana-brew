<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Shrinks admin uploads before they're published: fixes phone rotation,
 * scales down to fit $maxSize, and re-encodes as WebP (keeps transparency).
 * Anything GD can't handle is stored unchanged, so an upload never fails here.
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

    /** Store $file on the "public" disk under cafe/ and return its disk path. */
    public static function store(UploadedFile $file, int $maxSize): string
    {
        try {
            $webp = self::toWebp($file->getRealPath(), $maxSize);
        } catch (Throwable $e) {
            report($e);
            $webp = null;
        }

        if ($webp === null) {
            $path = $file->store(CafeSettings::UPLOAD_DIR, 'public');
        } else {
            $path = CafeSettings::UPLOAD_DIR.'/'.Str::random(40).'.webp';
            if (! Storage::disk('public')->put($path, $webp, 'public')) {
                $path = false;
            }
        }

        // The disk doesn't throw on failure; never save a reference to a file that isn't there
        if (! $path) {
            throw new RuntimeException('No se pudo guardar la imagen en '.Storage::disk('public')->path(CafeSettings::UPLOAD_DIR).' (¿permisos?).');
        }

        return $path;
    }

    /** WebP bytes, or null when the file should be kept as is. */
    private static function toWebp(string $path, int $maxSize): ?string
    {
        if (! function_exists('imagewebp')) {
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
        $image = self::fit($image, $maxSize);
        $image = self::orient($image, $path, $info[2]);

        imagealphablending($image, false);
        imagesavealpha($image, true);

        ob_start();
        $ok = imagewebp($image, null, self::QUALITY);
        $bytes = ob_get_clean();
        imagedestroy($image);

        if (! $ok || $bytes === '') {
            return null;
        }

        // Keep the original when re-encoding doesn't help (e.g. an already small WebP)
        return strlen($bytes) < filesize($path) || max($width, $height) > $maxSize ? $bytes : null;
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

    /** Scale down so the longest side is at most $maxSize (never scales up). */
    private static function fit(\GdImage $image, int $maxSize): \GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $ratio = $maxSize / max($width, $height);

        if ($ratio >= 1) {
            return $image;
        }

        $scaled = imagescale($image, max(1, (int) round($width * $ratio)), max(1, (int) round($height * $ratio)), IMG_BICUBIC);
        imagedestroy($image);

        return $scaled;
    }
}
