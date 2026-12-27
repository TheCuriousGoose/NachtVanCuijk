<?php

namespace Tests\Feature\Panel\Content;

use App\Enums\BlockPage;
use App\Enums\BlockType;
use App\Models\Event;
use App\Models\EventBlock;
use App\Models\EventPageDraft;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

abstract class EditorTestCase extends TestCase
{
    use RefreshDatabase;

    protected Event $event;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('public');
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->event = Event::factory()->active()->create(['starts_at' => '2027-03-05 17:00:00', 'snack_car_price' => 7.5]);

        // The screen itself belongs to the front end; these tests are about what it is given.
        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'nvc-editor-stub';
        @mkdir($directory.'/panel/editor', recursive: true);
        file_put_contents($directory.'/panel/editor/show.blade.php', '<p>editor</p>');
        view()->getFinder()->prependLocation($directory);
    }

    protected function url(string $action = '', BlockPage $page = BlockPage::Home, ?Event $event = null): string
    {
        $event ??= $this->event;

        return rtrim("/panel/edities/{$event->id}/paginas/{$page->value}/bewerken/{$action}", '/');
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<array<string, mixed>>  $items
     */
    protected function block(BlockType $type = BlockType::TextImage, array $attributes = [], array $items = [], BlockPage $page = BlockPage::Home, ?Event $event = null): EventBlock
    {
        $event ??= $this->event;
        $block = EventBlock::create($attributes + [
            'event_id' => $event->id,
            'page' => $page,
            'type' => $type,
            'position' => EventBlock::query()->where('event_id', $event->id)->where('page', $page->value)->count() + 1,
        ]);

        foreach ($items as $index => $item) {
            $block->items()->create($item + ['position' => $index + 1]);
        }

        return $block->load('items');
    }

    /** What the editor is given when it opens. @return array<string, mixed> */
    protected function open(BlockPage $page = BlockPage::Home): array
    {
        return $this->get($this->url(page: $page))->assertOk()->viewData('config');
    }

    /** @param  list<array<string, mixed>>  $blocks */
    protected function save(int $revision, array $blocks, BlockPage $page = BlockPage::Home): TestResponse
    {
        return $this->putJson($this->url('draft', $page), ['revision' => $revision, 'blocks' => $blocks]);
    }

    protected function publish(int $revision, BlockPage $page = BlockPage::Home): TestResponse
    {
        return $this->postJson($this->url('publish', $page), ['revision' => $revision]);
    }

    protected function discard(int $revision, BlockPage $page = BlockPage::Home): TestResponse
    {
        return $this->deleteJson($this->url('draft', $page), ['revision' => $revision]);
    }

    /** Opens, saves and publishes. @param  callable(array<int, array<string, mixed>>): array<int, array<string, mixed>>  $change */
    protected function change(callable $change, BlockPage $page = BlockPage::Home): TestResponse
    {
        $config = $this->open($page);
        $revision = $this->save($config['revision'], $change($config['blocks']), $page)->assertOk()->json('revision');

        return $this->publish($revision, $page);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed> a block as the editor makes a new one
     */
    protected function newBlock(BlockType $type, array $attributes = []): array
    {
        return $attributes + [
            'key' => 'n-'.fake()->unique()->lexify('??????'), 'id' => null, 'type' => $type->value, 'visible' => true,
            'title' => null, 'body' => null, 'button_label' => null, 'button_url' => null, 'image' => null, 'items' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    protected function newItem(array $attributes = []): array
    {
        return $attributes + [
            'key' => 'n-'.fake()->unique()->lexify('??????'), 'id' => null, 'title' => null, 'body' => null,
            'icon' => null, 'link_label' => null, 'link_url' => null, 'image' => null,
        ];
    }

    /** Uploads a photo to the draft and returns its path. */
    protected function uploadPhoto(BlockPage $page = BlockPage::Home, int $width = 1200): string
    {
        return $this->post($this->url('photos', $page), ['photo' => UploadedFile::fake()->image('foto.jpg', $width, 800)], ['Accept' => 'application/json'])
            ->assertCreated()->json('path');
    }

    protected function assertFile(string $path, bool $exists = true): void
    {
        $this->assertSame($exists, Storage::disk('public')->exists(substr($path, strlen('storage/'))), $path);
    }

    protected function draft(BlockPage $page = BlockPage::Home): ?EventPageDraft
    {
        return EventPageDraft::query()->where('event_id', $this->event->id)->where('page', $page->value)->first();
    }
}
