<?php

namespace Tests\Feature\Content;

use App\Enums\ImageFocus;
use App\Services\Images\ImageUploads;
use App\Support\Images\PageImage;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;

class ImageUploadsTest extends ContentTestCase
{
    public function test_a_large_photo_is_stored_with_narrower_copies(): void
    {
        $path = app(ImageUploads::class)->store(UploadedFile::fake()->image('groot.jpg', 3000, 2000), 'blocks');

        $this->assertMatchesRegularExpression('#^storage/blocks/[A-Za-z0-9]{32}-2200x1467\.webp$#', $path);
        $sizes = [];

        foreach (ImageUploads::widths($path, 2200) as $width => $file) {
            $sizes[$width] = array_slice(getimagesize(ImageUploads::absolutePath($file)), 0, 2);
        }

        $this->assertSame([480 => [480, 320], 900 => [900, 600], 1600 => [1600, 1067], 2200 => [2200, 1467]], $sizes);

        app(ImageUploads::class)->delete($path, 'blocks');
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_a_small_photo_is_never_enlarged(): void
    {
        $path = app(ImageUploads::class)->store(UploadedFile::fake()->image('klein.png', 640, 360), 'blocks');

        $this->assertStringContainsString('-640x360.', $path);
        $this->assertSame([480, 640], array_keys(ImageUploads::widths($path, 640)));
        $this->assertCount(2, Storage::disk('public')->allFiles());
    }

    public function test_a_photo_is_read_when_the_real_path_of_the_upload_is_refused(): void
    {
        $photo = UploadedFile::fake()->image('avatar.png', 640, 360);
        $upload = new class($photo->getPathname(), 'avatar.png', null, null, true) extends UploadedFile
        {
            public function getRealPath(): string|false
            {
                return false;
            }
        };

        $this->assertStringContainsString('-640x360.', app(ImageUploads::class)->store($upload, 'blocks'));
    }

    /** @return array<string, array{int}> */
    public static function orientations(): array
    {
        return array_combine(array_map(fn (int $value) => "orientation {$value}", range(1, 8)), array_map(fn (int $value) => [$value], range(1, 8)));
    }

    #[DataProvider('orientations')]
    public function test_a_phone_photo_is_turned_upright_and_loses_its_metadata(int $orientation): void
    {
        // What the upright picture looks like: a colour in each corner.
        $corners = ['tl' => [220, 0, 0], 'tr' => [0, 160, 0], 'bl' => [0, 0, 220], 'br' => [230, 230, 0]];
        [$width, $height] = [80, 40];
        $turned = $orientation >= 5;
        $stored = imagecreatetruecolor($turned ? $height : $width, $turned ? $width : $height);

        for ($y = 0; $y < imagesy($stored); $y++) {
            for ($x = 0; $x < imagesx($stored); $x++) {
                // Where this pixel of the camera file belongs in the upright picture (EXIF definition).
                [$u, $v] = match ($orientation) {
                    1 => [$x, $y],
                    2 => [$width - 1 - $x, $y],
                    3 => [$width - 1 - $x, $height - 1 - $y],
                    4 => [$x, $height - 1 - $y],
                    5 => [$y, $x],
                    6 => [$width - 1 - $y, $x],
                    7 => [$width - 1 - $y, $height - 1 - $x],
                    8 => [$y, $height - 1 - $x],
                };
                [$r, $g, $b] = $corners[($v < $height / 2 ? 't' : 'b').($u < $width / 2 ? 'l' : 'r')];
                imagesetpixel($stored, $x, $y, ($r << 16) | ($g << 8) | $b);
            }
        }

        $path = app(ImageUploads::class)->store($this->upload($this->jpegWithExif($stored, $orientation)), 'blocks');

        $file = ImageUploads::absolutePath($path);
        $result = imagecreatefromwebp($file);
        $this->assertSame([$width, $height], [imagesx($result), imagesy($result)]);

        foreach (['tl' => [20, 10], 'tr' => [60, 10], 'bl' => [20, 30], 'br' => [60, 30]] as $corner => [$x, $y]) {
            $colour = imagecolorsforindex($result, imagecolorat($result, $x, $y));
            $this->assertEqualsWithDelta($corners[$corner], [$colour['red'], $colour['green'], $colour['blue']], 45, $corner);
        }

        $bytes = file_get_contents($file);
        $this->assertStringNotContainsString('Exif', $bytes);
        $this->assertStringNotContainsString('GPS-GEHEIM', $bytes);
    }

    public function test_transparency_is_kept(): void
    {
        $image = imagecreatetruecolor(20, 20);
        imagesavealpha($image, true);
        imagealphablending($image, false);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        ob_start();
        imagepng($image);

        $path = app(ImageUploads::class)->store($this->upload((string) ob_get_clean(), 'logo.png'), 'sponsors');

        $result = imagecreatefromwebp(ImageUploads::absolutePath($path));
        $this->assertSame(127, imagecolorsforindex($result, imagecolorat($result, 10, 10))['alpha']);
    }

    public function test_only_uploads_of_the_folder_are_deleted(): void
    {
        Storage::disk('public')->put('games/logo.png', 'x');
        $uploads = app(ImageUploads::class);

        $uploads->delete('storage/games/logo.png', 'blocks');
        $uploads->delete('images/home/hero-900.jpg', 'blocks');
        $uploads->delete('storage/blocks/../games/logo.png', 'blocks');
        $uploads->delete(null, 'blocks');

        Storage::disk('public')->assertExists('games/logo.png');
        $this->assertFileExists(public_path('images/home/hero-900.jpg'));
    }

    public function test_the_page_image_of_an_upload(): void
    {
        $path = app(ImageUploads::class)->store(UploadedFile::fake()->image('a.jpg', 2000, 1000), 'blocks');

        $image = PageImage::for($path, 'Een foto', ImageFocus::TopLeft);

        $this->assertSame([asset($path), 2000, 1000, 'Een foto', '0% 0%'], [$image->src, $image->width, $image->height, $image->alt, $image->objectPosition]);
        $this->assertMatchesRegularExpression('#-900\.webp 900w, .+-1600\.webp 1600w, .+-2000x1000\.webp 2000w$#', $image->srcset);
    }

    public function test_the_page_image_of_a_bundled_photo(): void
    {
        $image = PageImage::for('images/home/hero-2200.jpg');

        $this->assertSame([2200, '', '50% 50%'], [$image->width, $image->alt, $image->objectPosition]);
        $this->assertSame(
            asset('images/home/hero-900.jpg').' 900w, '.asset('images/home/hero-1600.jpg').' 1600w, '.asset('images/home/hero-2200.jpg').' 2200w',
            $image->srcset,
        );
    }

    public function test_a_missing_image_gives_nothing(): void
    {
        $this->assertNull(PageImage::for(null));
        $this->assertNull(PageImage::for(''));
        $this->assertNull(PageImage::for('images/home/bestaat-niet.jpg'));
        $this->assertNull(PageImage::for('storage/blocks/weg-10x10.webp'));
    }

    private function jpegWithExif(GdImage $image, int $orientation): string
    {
        ob_start();
        imagejpeg($image, null, 95);
        $jpeg = (string) ob_get_clean();

        // A TIFF block with one entry, the orientation, and a comment that stands for location data.
        $tiff = 'II'.pack('vV', 42, 8).pack('v', 1).pack('vvVvv', 0x0112, 3, 1, $orientation, 0).pack('V', 0);
        $exif = "Exif\0\0".$tiff;
        $comment = 'GPS-GEHEIM';

        return substr($jpeg, 0, 2)
            ."\xFF\xE1".pack('n', strlen($exif) + 2).$exif
            ."\xFF\xFE".pack('n', strlen($comment) + 2).$comment
            .substr($jpeg, 2);
    }
}
