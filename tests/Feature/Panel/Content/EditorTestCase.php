<?php

namespace Tests\Feature\Panel\Content;

use App\Enums\BlockType;
use App\Enums\StandardPage;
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

        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'nvc-editor-stub';
        @mkdir($directory.'/panel/editor', recursive: true);
        file_put_contents($directory.'/panel/editor/show.blade.php', '<p>editor</p>');
        view()->getFinder()->prependLocation($directory);
    }

    protected function url(string $action = '', StandardPage $page = StandardPage::Home, ?Event $event = null): string
    {
        $event ??= $this->event;

        return rtrim("/panel/events/{$event->id}/pages/{$page->value}/editor/{$action}", '/');
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<array<string, mixed>>  $items
     */
    protected function block(BlockType $type = BlockType::TextImage, array $attributes = [], array $items = [], StandardPage $page = StandardPage::Home, ?Event $event = null): EventBlock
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

    protected function open(StandardPage $page = StandardPage::Home): array
    {
        return $this->get($this->url(page: $page))->assertOk()->viewData('config');
    }

    /** @param list<array<string, mixed>> $blocks */
    protected function save(int $revision, array $blocks, StandardPage $page = StandardPage::Home): TestResponse
    {
        return $this->putJson($this->url('draft', $page), ['revision' => $revision, 'blocks' => $blocks]);
    }

    protected function publish(int $revision, StandardPage $page = StandardPage::Home): TestResponse
    {
        return $this->postJson($this->url('publish', $page), ['revision' => $revision]);
    }

    protected function discard(int $revision, StandardPage $page = StandardPage::Home): TestResponse
    {
        return $this->deleteJson($this->url('draft', $page), ['revision' => $revision]);
    }

    protected function change(callable $change, StandardPage $page = StandardPage::Home): TestResponse
    {
        $config = $this->open($page);
        $revision = $this->save($config['revision'], $change($config['blocks']), $page)->assertOk()->json('revision');

        return $this->publish($revision, $page);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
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

    protected function uploadPhoto(StandardPage $page = StandardPage::Home, int $width = 1200): string
    {
        return $this->post($this->url('photos', $page), ['photo' => UploadedFile::fake()->image('foto.jpg', $width, 800)], ['Accept' => 'application/json'])
            ->assertCreated()->json('path');
    }

    protected function assertFile(string $path, bool $exists = true): void
    {
        $this->assertSame($exists, Storage::disk('public')->exists(substr($path, strlen('storage/'))), $path);
    }

    protected function draft(StandardPage $page = StandardPage::Home): ?EventPageDraft
    {
        return EventPageDraft::query()->where('event_id', $this->event->id)->where('page', $page->value)->first();
    }
}
