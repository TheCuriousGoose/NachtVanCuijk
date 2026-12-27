<?php

namespace Tests\Feature\Panel\Content;

use App\Enums\BlockPage;
use App\Enums\BlockType;
use App\Models\Event;
use App\Models\EventBlock;
use App\Models\EventBlockItem;
use App\Services\Content\PageBlocks;
use App\Services\Images\ImageUploads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Uploading photos into a draft, and removing files once nothing needs them. */
class DraftPhotoTest extends EditorTestCase
{
    private function image(string $path): array
    {
        return ['path' => $path, 'alt' => 'Een foto', 'focus' => 'left'];
    }

    public function test_a_photo_is_stored_for_the_draft_only(): void
    {
        $this->block(BlockType::TextImage, ['title' => 'T']);
        $config = $this->open();

        $response = $this->post($this->url('photos'), ['photo' => UploadedFile::fake()->image('foto.jpg', 3000, 2000)], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('width', 2200)
            ->assertJsonPath('height', 1467);
        $path = $response->json('path');

        $this->assertStringStartsWith('storage/blocks/', $path);
        $response->assertJsonPath('url', asset($path));
        $this->assertFile($path);
        $this->assertNull(EventBlock::sole()->image_path);
        // Uploading is no new revision.
        $this->assertSame([false, $config['revision']], [$this->draft()->hasDraft(), $this->draft()->revision]);

        $blocks = $config['blocks'];
        $blocks[0]['image'] = $this->image($path);
        $revision = $this->save($config['revision'], $blocks)->assertOk()->json('revision');
        $this->publish($revision)->assertOk()->assertJsonPath('blocks.0.image.path', $path);

        $block = EventBlock::sole();
        $this->assertSame([$path, 'Een foto', 'left'], [$block->image_path, $block->image_alt, $block->image_focus->value]);
        $this->assertFile($path);
    }

    public function test_only_photos_are_accepted(): void
    {
        foreach ([
            UploadedFile::fake()->createWithContent('a.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            UploadedFile::fake()->createWithContent('a.jpg', '<?php echo 1;'),
            UploadedFile::fake()->image('groot.jpg')->size(ImageUploads::MAX_KILOBYTES + 1),
        ] as $file) {
            $this->post($this->url('photos'), ['photo' => $file], ['Accept' => 'application/json'])
                ->assertStatus(422)->assertJsonValidationErrors('photo');
        }

        $this->postJson($this->url('photos'))->assertStatus(422)->assertJsonValidationErrors('photo');
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_photos_of_this_edition_may_be_used_and_no_others(): void
    {
        Storage::disk('public')->put('blocks/eigen.webp', 'x');
        Storage::disk('public')->put('blocks/ander.webp', 'x');
        $this->block(BlockType::Photos, [], [['image_path' => 'storage/blocks/eigen.webp']], BlockPage::About);
        $this->block(BlockType::Photos, [], [['image_path' => 'storage/blocks/ander.webp']], event: Event::factory()->create());
        $block = $this->block(BlockType::TextImage);
        $aboutUpload = $this->uploadPhoto(BlockPage::About);
        $config = $this->open();
        $blocks = $config['blocks'];

        foreach (['storage/blocks/ander.webp', $aboutUpload] as $path) {
            $blocks[0]['image'] = $this->image($path);
            $this->save($config['revision'], $blocks)->assertStatus(422)->assertJsonValidationErrors("b{$block->id}.image");
        }

        $blocks[0]['image'] = $this->image('storage/blocks/eigen.webp');
        $this->save($config['revision'], $blocks)->assertOk();
    }

    public function test_publishing_removes_replaced_and_unused_files(): void
    {
        $old = $this->uploadPhoto();
        $block = $this->block(BlockType::TextImage, ['image_path' => $old]);
        $gallery = $this->block(BlockType::Photos, [], [['image_path' => $shared = $this->uploadPhoto()]]);
        $unused = $this->uploadPhoto();
        $new = $this->uploadPhoto(width: 2000);

        $this->change(function (array $blocks) use ($new, $shared): array {
            $blocks[0]['image'] = $this->image($new);
            $blocks[1]['items'] = [];
            // Another block keeps showing it.
            $blocks[] = $this->newBlock(BlockType::TextImage, ['image' => $this->image($shared)]);

            return $blocks;
        })->assertOk();

        $this->assertFile($old, false);
        $this->assertFile($unused, false);
        $this->assertFile($new);
        $this->assertFile($shared);
        // With its narrower versions.
        $this->assertCount(count(ImageUploads::widths($new, 2000)) + count(ImageUploads::widths($shared, 1200)), Storage::disk('public')->allFiles());
    }

    public function test_bundled_files_are_never_deleted(): void
    {
        $this->block(BlockType::TextImage, ['image_path' => 'images/home/hero-900.jpg']);

        $this->change(function (array $blocks): array {
            $blocks[0]['image'] = null;

            return $blocks;
        })->assertOk();

        $this->assertNull(EventBlock::sole()->image_path);
        $this->assertFileExists(public_path('images/home/hero-900.jpg'));
    }

    public function test_discarding_removes_its_uploads_but_nothing_that_is_published(): void
    {
        $published = $this->uploadPhoto();
        $this->block(BlockType::TextImage, ['image_path' => $published]);
        $config = $this->open();
        $upload = $this->uploadPhoto();
        $blocks = $config['blocks'];
        $blocks[0]['image'] = $this->image($upload);
        $revision = $this->save($config['revision'], $blocks)->json('revision');

        $this->discard($revision)->assertOk();

        $this->assertFile($upload, false);
        $this->assertFile($published);
    }

    public function test_a_file_that_leaves_the_page_stays_while_another_draft_needs_it(): void
    {
        $photo = $this->uploadPhoto();
        $this->block(BlockType::TextImage, ['image_path' => $photo]);
        $this->block(BlockType::TextImage, page: BlockPage::About);
        $about = $this->open(BlockPage::About);
        $blocks = $about['blocks'];
        $blocks[0]['image'] = $this->image($photo);
        $revision = $this->save($about['revision'], $blocks, BlockPage::About)->assertOk()->json('revision');

        $this->change(function (array $blocks): array {
            $blocks[0]['image'] = null;

            return $blocks;
        })->assertOk();

        $this->assertFile($photo);
        $this->discard($revision, BlockPage::About)->assertOk();
        $this->assertFile($photo, false);
    }

    public function test_a_photo_of_a_new_item_is_published_and_goes_away_with_it(): void
    {
        $this->block(BlockType::Columns);
        $path = $this->uploadPhoto();

        $this->change(function (array $blocks) use ($path): array {
            $blocks[0]['items'][] = $this->newItem(['title' => 'Nieuw', 'image' => $this->image($path)]);

            return $blocks;
        })->assertOk();

        $this->assertSame($path, EventBlockItem::sole()->image_path);
        $this->assertFile($path);

        $this->change(function (array $blocks): array {
            $blocks[0]['items'] = [];

            return $blocks;
        })->assertOk();

        $this->assertFile($path, false);
    }

    public function test_deleting_an_edition_removes_the_uploads_of_its_drafts(): void
    {
        $this->block();
        $upload = $this->uploadPhoto();
        $this->event->update(['is_active' => false]);
        $pages = app(PageBlocks::class);
        $images = $pages->imagesOfEvent($this->event);
        $this->event->delete();
        $pages->release($images);

        $this->assertContains($upload, $images);
        $this->assertFile($upload, false);
        $this->assertNull($this->draft());
    }
}
