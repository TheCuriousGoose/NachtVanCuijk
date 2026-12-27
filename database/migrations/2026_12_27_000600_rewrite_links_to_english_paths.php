<?php

use App\Enums\StandardPage;
use App\Models\Event;
use App\Services\Content\DraftBlockValidator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The public addresses became English. Links that organisers stored to the old ones are
     * rewritten; other text and links to other sites stay as they are.
     */
    private const PATHS = [
        '/over-ons' => '/about',
        '/inschrijven' => '/signup',
        '/inschrijven/bevestiging' => '/signup/confirmation',
        '/competities' => '/competitions',
        '/algemene-voorwaarden' => '/terms',
    ];

    public function up(): void
    {
        $this->rewrite(self::PATHS);
    }

    public function down(): void
    {
        $this->rewrite(array_flip(self::PATHS));
    }

    /** @param  array<string, string>  $paths */
    private function rewrite(array $paths): void
    {
        DB::transaction(function () use ($paths): void {
            // Drafts that are up to date with their page must stay so after the page changes.
            $current = DB::table('event_page_drafts')->get()
                ->filter(fn (object $draft) => (json_decode($draft->content, true)['base'] ?? null) === $this->fingerprint($draft))
                ->pluck('id')->flip();

            foreach (['event_blocks' => 'button_url', 'event_block_items' => 'link_url'] as $table => $link) {
                foreach (DB::table($table)->orderBy('id')->get(['id', $link, 'body']) as $row) {
                    $changes = array_filter([
                        $link => $this->link($row->$link, $paths),
                        'body' => $this->text($row->body, $paths),
                    ], fn (?string $value, string $column) => $value !== $row->$column, ARRAY_FILTER_USE_BOTH);

                    if ($changes !== []) {
                        DB::table($table)->where('id', $row->id)->update($changes);
                    }
                }
            }

            foreach (DB::table('menu_items')->get(['id', 'link']) as $row) {
                if (($new = $this->link($row->link, $paths)) !== $row->link) {
                    DB::table('menu_items')->where('id', $row->id)->update(['link' => $new]);
                }
            }

            $button = DB::table('settings')->where('key', 'header_button_link')->value('value');

            if (($new = $this->link($button, $paths)) !== $button) {
                DB::table('settings')->where('key', 'header_button_link')->update(['value' => $new]);
            }

            foreach (DB::table('event_page_drafts')->get() as $draft) {
                $this->rewriteDraft($draft, $paths, $current->has($draft->id));
            }
        });
    }

    /** A link that is exactly an old path, with or without a query or fragment behind it. */
    private function link(?string $link, array $paths): ?string
    {
        if ($link === null || preg_match('~^([^?#]*?)/?([?#].*)?$~s', $link, $parts) !== 1) {
            return $link;
        }

        return isset($paths[$parts[1]]) ? $paths[$parts[1]].($parts[2] ?? '') : $link;
    }

    /** The targets of the Markdown links in a text. */
    private function text(?string $text, array $paths): ?string
    {
        if ($text === null) {
            return null;
        }

        return preg_replace_callback(
            '~(\]\([ \t]*<?|^[ \t]{0,3}\[[^\]\n]+\]:[ \t]*<?)(/[^\s)>]*)~m',
            fn (array $match) => $match[1].$this->link($match[2], $paths),
            $text,
        ) ?? $text;
    }

    private function rewriteDraft(object $draft, array $paths, bool $current): void
    {
        $content = json_decode($draft->content, true);
        $before = $content;

        foreach ($content['blocks'] ?? [] as $index => $block) {
            $block['button_url'] = $this->link($block['button_url'] ?? null, $paths);
            $block['body'] = $this->text($block['body'] ?? null, $paths);

            foreach ($block['items'] ?? [] as $position => $item) {
                $block['items'][$position]['link_url'] = $this->link($item['link_url'] ?? null, $paths);
                $block['items'][$position]['body'] = $this->text($item['body'] ?? null, $paths);
            }

            $content['blocks'][$index] = $block;
        }

        if ($current) {
            $content['base'] = $this->fingerprint($draft);
        }

        if ($content !== $before) {
            DB::table('event_page_drafts')->where('id', $draft->id)
                ->update(['content' => json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);
        }
    }

    /**
     * What the editor uses to notice that the published page changed. Only reached when there are
     * drafts, so a fresh install needs no application classes here.
     */
    private function fingerprint(object $draft): string
    {
        $event = Event::query()->findOrFail($draft->event_id);

        return app(DraftBlockValidator::class)->fingerprint($event->pageBlocks(StandardPage::from($draft->page))->get());
    }
};
