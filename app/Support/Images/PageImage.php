<?php

namespace App\Support\Images;

use App\Enums\ImageFocus;
use App\Services\Images\ImageUploadService;

final readonly class PageImage
{
    public function __construct(
        public string $src,
        public string $srcset,
        public int $width,
        public int $height,
        public string $alt,
        public string $objectPosition,
    ) {}

    public static function for(?string $path, ?string $alt = null, ?ImageFocus $focus = null): ?self
    {
        if (blank($path) || ! is_file($file = ImageUploadService::absolutePath($path))) {
            return null;
        }

        $size = ImageUploadService::sizeFromName($path) ?? (getimagesize($file) ?: null);

        if ($size === null) {
            return null;
        }

        [$width, $height] = $size;
        $srcset = [];

        foreach (ImageUploadService::widths($path, $width) as $variantWidth => $variant) {
            $srcset[] = asset($variant).' '.$variantWidth.'w';
        }

        return new self(
            src: asset($path),
            srcset: implode(', ', $srcset),
            width: $width,
            height: $height,
            alt: (string) $alt,
            objectPosition: ($focus ?? ImageFocus::Center)->objectPosition(),
        );
    }
}
