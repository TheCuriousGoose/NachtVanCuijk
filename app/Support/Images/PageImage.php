<?php

namespace App\Support\Images;

use App\Enums\ImageFocus;
use App\Services\Images\ImageUploads;

/** Everything a page needs for one photo: an <img> with srcset, size, alt and object-position. */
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

    /** @return self|null null without a path, or when the file is not there */
    public static function for(?string $path, ?string $alt = null, ?ImageFocus $focus = null): ?self
    {
        if (blank($path) || ! is_file($file = ImageUploads::absolutePath($path))) {
            return null;
        }

        // Uploads carry their size in the name; other files are measured.
        $size = ImageUploads::sizeFromName($path) ?? (getimagesize($file) ?: null);

        if ($size === null) {
            return null;
        }

        [$width, $height] = $size;
        $srcset = [];

        foreach (ImageUploads::widths($path, $width) as $variantWidth => $variant) {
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
