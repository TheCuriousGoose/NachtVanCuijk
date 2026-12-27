<?php

namespace Tests\Feature\Panel\Content;

use App\Models\CompetitionGame;
use App\Models\Sponsor;
use App\Models\TimelineItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Feature\Panel\PanelTestCase;

/** The upload rules that games, sponsors and timeline items share. */
class ImageUploadTest extends PanelTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->actingAs($this->panelUser());
    }

    /** @return array<string, array{class-string<Model>, string, string, string, string, array<string, string>}> */
    public static function resources(): array
    {
        return [
            // model, route, folder, column, form field, other input
            'games' => [CompetitionGame::class, 'games', 'games', 'image_path', 'image', ['title' => 'Rocket League']],
            'sponsors' => [Sponsor::class, 'sponsors', 'sponsors', 'logo_path', 'logo', ['name' => 'Bakkerij']],
            'timeline' => [TimelineItem::class, 'timeline', 'timeline', 'image_path', 'image', ['title' => 'Start', 'happened_on' => '2019-12-19']],
        ];
    }

    #[DataProvider('resources')]
    public function test_an_upload_is_stored_as_webp_under_a_random_name(string $model, string $route, string $folder, string $column, string $field, array $input): void
    {
        $this->post(route("panel.{$route}.store"), $input + [$field => UploadedFile::fake()->image('Mijn Foto.PNG', 640, 360)])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route("panel.{$route}.index"));

        $path = $model::query()->sole()->{$column};
        // The type and size of the stored file, not of what was sent.
        $this->assertMatchesRegularExpression("#^storage/{$folder}/[A-Za-z0-9]{32}-640x360\\.webp$#", $path);
        Storage::disk('public')->assertExists(substr($path, 8));
    }

    #[DataProvider('resources')]
    public function test_the_accepted_types_and_limits(string $model, string $route, string $folder, string $column, string $field, array $input): void
    {
        foreach ([
            UploadedFile::fake()->image('a.jpg', 10, 10),
            UploadedFile::fake()->image('b.jpeg', 10, 10),
            UploadedFile::fake()->image('c.webp', 10, 10),
            UploadedFile::fake()->image('wide.png', 4000, 10),
            UploadedFile::fake()->image('heavy.jpg', 10, 10)->size(15360),
        ] as $file) {
            $this->post(route("panel.{$route}.store"), $input + [$field => $file])->assertSessionHasNoErrors();
        }

        $this->assertSame(5, $model::query()->count());
    }

    /** @return array<string, array{string}> */
    public static function badFiles(): array
    {
        return array_map(fn (string $case) => [$case], array_combine(
            $cases = ['php as jpg', 'php', 'php named image', 'svg', 'svg as png', 'gif', 'png named php', 'too heavy', 'too many pixels', 'damaged', 'not a file'],
            $cases,
        ));
    }

    #[DataProvider('badFiles')]
    public function test_bad_files_are_refused(string $case): void
    {
        $svg = '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><script>alert(1)</script></svg>';
        // The fake file must stay in scope: its temporary file disappears with it.
        $source = UploadedFile::fake()->image('a.png', 10, 10);
        $png = file_get_contents($source->getPathname());

        $file = match ($case) {
            'php as jpg' => $this->realUpload('photo.jpg', '<?php system($_GET["c"]);'),
            'php' => $this->realUpload('shell.php', '<?php system($_GET["c"]);'),
            'php named image' => $this->realUpload('photo.php.png', '<?php echo 1;'),
            'svg' => $this->realUpload('logo.svg', $svg),
            'svg as png' => $this->realUpload('logo.png', $svg),
            'gif' => UploadedFile::fake()->image('a.gif', 10, 10),
            'png named php' => $this->realUpload('image.php', $png),
            'too heavy' => UploadedFile::fake()->image('a.jpg', 10, 10)->size(15361),
            // Only the header, claiming 400 megapixels: refused before anything is decoded.
            'too many pixels' => $this->realUpload('huge.png', substr_replace($png, pack('NN', 20000, 20000), 16, 8)),
            'damaged' => $this->realUpload('broken.png', substr($png, 0, 40)),
            'not a file' => 'images/sponsors/avm.png',
        };

        foreach (self::resources() as [$model, $route, , , $field, $input]) {
            $this->post(route("panel.{$route}.store"), $input + [$field => $file])
                ->assertSessionHasErrors($field);

            $this->assertSame(0, $model::query()->count());
        }

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    #[DataProvider('resources')]
    public function test_replacing_an_upload_removes_the_old_file(string $model, string $route, string $folder, string $column, string $field, array $input): void
    {
        $record = $this->recordWithUpload($model, $column, $folder);

        $this->put(route("panel.{$route}.update", $record), $input + [$field => UploadedFile::fake()->image('new.jpg')])
            ->assertSessionHasNoErrors();

        $new = $record->refresh()->{$column};
        $this->assertNotSame("storage/{$folder}/old.png", $new);
        $this->assertSame([substr($new, 8)], Storage::disk('public')->allFiles());
    }

    #[DataProvider('resources')]
    public function test_saving_without_a_file_keeps_the_image(string $model, string $route, string $folder, string $column, string $field, array $input): void
    {
        $record = $this->recordWithUpload($model, $column, $folder);

        $this->put(route("panel.{$route}.update", $record), $input)->assertSessionHasNoErrors();

        $this->assertSame("storage/{$folder}/old.png", $record->refresh()->{$column});
        Storage::disk('public')->assertExists("{$folder}/old.png");
    }

    #[DataProvider('resources')]
    public function test_a_failing_insert_leaves_no_file_behind(string $model, string $route, string $folder, string $column, string $field, array $input): void
    {
        $this->failOn('insert into');

        $this->post(route("panel.{$route}.store"), $input + [$field => UploadedFile::fake()->image('new.jpg')])
            ->assertServerError();

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    #[DataProvider('resources')]
    public function test_a_failing_update_keeps_the_old_file_only(string $model, string $route, string $folder, string $column, string $field, array $input): void
    {
        $record = $this->recordWithUpload($model, $column, $folder);
        $this->failOn('update');

        $this->put(route("panel.{$route}.update", $record), $input + [$field => UploadedFile::fake()->image('new.jpg')])
            ->assertServerError();

        $this->assertSame("storage/{$folder}/old.png", $record->refresh()->{$column});
        $this->assertSame(["{$folder}/old.png"], Storage::disk('public')->allFiles());
    }

    #[DataProvider('resources')]
    public function test_a_failing_delete_keeps_the_file(string $model, string $route, string $folder, string $column, string $field, array $input): void
    {
        $record = $this->recordWithUpload($model, $column, $folder);
        $this->failOn('delete');

        $this->delete(route("panel.{$route}.destroy", $record))->assertServerError();

        $this->assertModelExists($record);
        Storage::disk('public')->assertExists("{$folder}/old.png");
    }

    #[DataProvider('resources')]
    public function test_deleting_removes_the_upload(string $model, string $route, string $folder, string $column, string $field, array $input): void
    {
        $record = $this->recordWithUpload($model, $column, $folder);

        $this->delete(route("panel.{$route}.destroy", $record))
            ->assertRedirect(route("panel.{$route}.index"))
            ->assertSessionHas('success');

        $this->assertModelMissing($record);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    #[DataProvider('resources')]
    public function test_bundled_images_are_never_deleted(string $model, string $route, string $folder, string $column, string $field, array $input): void
    {
        $bundled = 'images/sponsors/avm.png';
        // A file with the same name on the disk must survive too.
        Storage::disk('public')->put($bundled, 'x');
        $replaced = $model::factory()->create([$column => $bundled]);
        $deleted = $model::factory()->create([$column => $bundled]);

        $this->put(route("panel.{$route}.update", $replaced), $input + [$field => UploadedFile::fake()->image('new.jpg')])
            ->assertSessionHasNoErrors();
        $this->delete(route("panel.{$route}.destroy", $deleted))->assertSessionHas('success');

        $this->assertFileExists(public_path($bundled));
        Storage::disk('public')->assertExists($bundled);
    }

    #[DataProvider('resources')]
    public function test_a_file_that_another_record_shows_is_kept(string $model, string $route, string $folder, string $column, string $field, array $input): void
    {
        $first = $this->recordWithUpload($model, $column, $folder);
        $second = $model::factory()->create([$column => "storage/{$folder}/old.png"]);

        $this->delete(route("panel.{$route}.destroy", $first));

        Storage::disk('public')->assertExists("{$folder}/old.png");
        $this->assertModelExists($second);
    }

    #[DataProvider('resources')]
    public function test_a_file_that_cannot_be_written_is_reported(string $model, string $route, string $folder, string $column, string $field, array $input): void
    {
        $disk = Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('put')->andReturn(false);
        $disk->shouldReceive('delete');
        Storage::set('public', $disk);

        $this->post(route("panel.{$route}.store"), $input + [$field => UploadedFile::fake()->image('new.jpg')])
            ->assertSessionHasErrors($field);

        $this->assertSame(0, $model::query()->count());
    }

    #[DataProvider('resources')]
    public function test_the_forms_accept_files(string $model, string $route, string $folder, string $column, string $field, array $input): void
    {
        $record = $this->recordWithUpload($model, $column, $folder);

        foreach ([route("panel.{$route}.create"), route("panel.{$route}.edit", $record)] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('enctype="multipart/form-data"', false)
                ->assertSee('type="file" name="'.$field.'"', false);
        }

        $this->get(route("panel.{$route}.edit", $record))->assertSee("storage/{$folder}/old.png");
        $this->get(route("panel.{$route}.index"))->assertSee("storage/{$folder}/old.png");
    }

    /** A real upload, so that the type is read from the content and not from the file name. */
    private function realUpload(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'nvc');
        file_put_contents($path, $content);
        $this->beforeApplicationDestroyed(fn () => @unlink($path));

        return new UploadedFile($path, $name, 'image/jpeg', null, true);
    }

    private function recordWithUpload(string $model, string $column, string $folder): Model
    {
        Storage::disk('public')->put("{$folder}/old.png", 'old');

        return $model::factory()->create([$column => "storage/{$folder}/old.png"]);
    }

    /** Makes the first query of this kind on an image table fail. */
    private function failOn(string $start): void
    {
        DB::beforeExecuting(function (string $query) use ($start): void {
            if (str_starts_with($query, $start) && preg_match('/competition_games|sponsors|timeline_items/', $query)) {
                throw new RuntimeException('Database failure.');
            }
        });
    }
}
