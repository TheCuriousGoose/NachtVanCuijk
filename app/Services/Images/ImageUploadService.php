<?php

namespace App\Services\Images;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

// Re-encoding drops the metadata, GPS included. Stored: the widest file; narrower ones sit next to it.
class ImageUploadService
{
    public const MAX_KILOBYTES = 15360;

    public const MAX_WIDTH = 2200;

    public const VARIANT_WIDTHS = [480, 900, 1600];

    // Far beyond a 50 megapixel phone photo the server runs out of memory.
    private const MAX_PIXELS = 64_000_000;

    private const PREFIX = 'storage/';

    private const UPLOAD_NAME = '~-(\d+)x(\d+)\.(webp|jpg|png)$~';

    private const BUNDLED_NAME = '~^(images/home/[A-Za-z_-]+)-\d+\.(jpg|webp)$~';

    /** @throws ValidationException */
    public function store(UploadedFile $file, string $folder, string $field = 'image'): string
    {
        // Several big photos in one request take a while: start the time limit again for each.
        if ((int) ini_get('max_execution_time') > 0) {
            set_time_limit(60);
        }

        [$image, $type] = $this->read($file, $field);
        $width = imagesx($image);
        $height = imagesy($image);
        $format = function_exists('imagewebp') ? 'webp' : ($type === IMAGETYPE_JPEG ? 'jpg' : 'png');
        $name = $folder.'/'.Str::random(32)."-{$width}x{$height}";
        $files = ["{$name}.{$format}" => $image];

        foreach (self::VARIANT_WIDTHS as $variant) {
            if ($variant < $width) {
                $files["{$name}-{$variant}.{$format}"] = $this->resize($image, $variant, max(1, (int) round($height * $variant / $width)));
            }
        }

        $written = [];

        foreach ($files as $path => $version) {
            if (! Storage::disk('public')->put($path, $this->encode($version, $format))) {
                Storage::disk('public')->delete($written);

                $this->fail($field, 'De afbeelding kon niet worden opgeslagen. Controleer of de server in de map storage mag schrijven.');
            }

            $written[] = $path;
        }

        return self::PREFIX."{$name}.{$format}";
    }

    // Only uploads are removed, never bundled files.
    public function delete(?string $path, string $folder): void
    {
        if ($path === null || ! str_starts_with($path, self::PREFIX.$folder.'/') || str_contains($path, '..')) {
            return;
        }

        $files = [$path];

        if (preg_match(self::UPLOAD_NAME, $path) === 1) {
            foreach (self::VARIANT_WIDTHS as $variant) {
                $files[] = self::variantPath($path, $variant);
            }
        }

        Storage::disk('public')->delete(array_map(fn (string $file) => substr($file, strlen(self::PREFIX)), $files));
    }

    public static function absolutePath(string $path): string
    {
        return str_starts_with($path, self::PREFIX)
            ? Storage::disk('public')->path(substr($path, strlen(self::PREFIX)))
            : public_path($path);
    }

    /** @return array{int, int}|null */
    public static function sizeFromName(string $path): ?array
    {
        return preg_match(self::UPLOAD_NAME, $path, $match) === 1 ? [(int) $match[1], (int) $match[2]] : null;
    }

    /** @return array<int, string> */
    public static function widths(string $path, int $width): array
    {
        $widths = [$width => $path];

        if (self::sizeFromName($path) !== null) {
            foreach (self::VARIANT_WIDTHS as $variant) {
                if ($variant < $width && is_file(self::absolutePath($file = self::variantPath($path, $variant)))) {
                    $widths[$variant] = $file;
                }
            }
        } elseif (preg_match(self::BUNDLED_NAME, $path, $match) === 1) {
            foreach (glob(public_path("{$match[1]}-*.{$match[2]}")) ?: [] as $file) {
                if (preg_match('~-(\d+)\.[a-z]+$~', $file, $found) === 1) {
                    $widths[(int) $found[1]] = "{$match[1]}-{$found[1]}.{$match[2]}";
                }
            }
        } elseif (str_starts_with($path, 'images/')) {
            $stem = preg_replace('~\.[a-z]+$~i', '', $path);

            foreach (glob(public_path("{$stem}-*.webp")) ?: [] as $file) {
                if (preg_match('~-(\d+)\.webp$~', $file, $found) === 1 && (int) $found[1] <= $width) {
                    $widths[(int) $found[1]] = "{$stem}-{$found[1]}.webp";
                }
            }
        }

        ksort($widths);

        return $widths;
    }

    private static function variantPath(string $path, int $width): string
    {
        return preg_replace('~\.([a-z]+)$~', "-{$width}.$1", $path);
    }

    /** @return array{GdImage, int} */
    private function read(UploadedFile $file, string $field): array
    {
        // Not getRealPath(): Windows refuses that in C:\Windows\Temp, where Apache and IIS keep uploads.
        $path = $file->getPathname();
        $info = $path === '' ? false : @getimagesize($path);
        $unreadable = 'Deze foto kan niet worden gelezen. Kies een JPG-, PNG- of WebP-afbeelding.';

        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            $this->fail($field, $unreadable);
        }

        [$width, $height, $type] = $info;

        if ($width * $height > self::MAX_PIXELS || ! $this->makeRoomFor($width * $height)) {
            $this->fail($field, 'Deze foto is te groot om te verwerken. Verklein hem eerst, bijvoorbeeld tot 4000 pixels breed.');
        }

        // Warnings about a damaged file are answered with a message, not an error page.
        $source = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
        };

        if ($source === false) {
            $this->fail($field, $unreadable);
        }

        imagepalettetotruecolor($source);
        $orientation = $type === IMAGETYPE_JPEG && function_exists('exif_read_data')
            ? (int) (@exif_read_data($path)['Orientation'] ?? 1)
            : 1;

        // Shrink first and turn afterwards: turning needs a second copy in memory.
        $scale = min(1, self::MAX_WIDTH / ($orientation >= 5 ? $height : $width));
        $image = $this->resize($source, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
        unset($source);

        return [$this->upright($image, $orientation), $type];
    }

    private function upright(GdImage $image, int $orientation): GdImage
    {
        // imagerotate turns against the clock.
        $turn = match ($orientation) {
            3 => 180,
            5, 6 => 270,
            7, 8 => 90,
            default => 0,
        };

        if ($turn !== 0) {
            $image = imagerotate($image, $turn, 0);
            imagesavealpha($image, true);
        }

        if (in_array($orientation, [2, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        } elseif ($orientation === 4) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }

        return $image;
    }

    private function resize(GdImage $source, int $width, int $height): GdImage
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagecopyresampled($image, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));

        return $image;
    }

    private function encode(GdImage $image, string $format): string
    {
        ob_start();

        match ($format) {
            'webp' => imagewebp($image, null, 82),
            'jpg' => imagejpeg($image, null, 84),
            'png' => imagepng($image),
        };

        return (string) ob_get_clean();
    }

    // Decoding takes about five bytes a pixel.
    private function makeRoomFor(int $pixels): bool
    {
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        $needed = memory_get_usage(true) + $pixels * 5 + 48 * 1024 * 1024;

        return $limit <= 0 || $needed <= $limit || ini_set('memory_limit', (string) $needed) !== false;
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
