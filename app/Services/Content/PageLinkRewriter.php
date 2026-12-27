<?php

namespace App\Services\Content;

use App\Models\EventBlock;
use App\Models\EventBlockItem;
use App\Models\EventPageDraft;
use App\Models\MenuItem;
use App\Services\Settings\SiteMenu;
use App\Services\Settings\SiteSettings;

class PageLinkRewriter
{
    public const string TEXT_LINK = '~(\]\([ \t]*<?|^[ \t]{0,3}\[[^\]\n]+\]:[ \t]*<?)(/[^\s)>]*)~m';

    public function __construct(
        private readonly DraftBlockValidator $blocks,
        private readonly SiteMenu $menu,
        private readonly SiteSettings $settings,
    ) {}

    public function rewrite(string $from, string $to): void
    {
        $current = EventPageDraft::query()->get()
            ->filter(fn (EventPageDraft $draft) => ($draft->content['base'] ?? null) === $this->fingerprint($draft));

        EventBlock::query()->orderBy('id')->each(function (EventBlock $block) use ($from, $to): void {
            $block->button_url = $this->link($block->button_url, $from, $to);
            $block->body = $this->text($block->body, $from, $to);
            $block->save();
        });
        EventBlockItem::query()->orderBy('id')->each(function (EventBlockItem $item) use ($from, $to): void {
            $item->link_url = $this->link($item->link_url, $from, $to);
            $item->body = $this->text($item->body, $from, $to);
            $item->save();
        });

        foreach (EventPageDraft::query()->get() as $draft) {
            $content = $draft->content;

            foreach ($content['blocks'] ?? [] as $index => $block) {
                $block['button_url'] = $this->link($block['button_url'] ?? null, $from, $to);
                $block['body'] = $this->text($block['body'] ?? null, $from, $to);

                foreach ($block['items'] ?? [] as $position => $item) {
                    $block['items'][$position]['link_url'] = $this->link($item['link_url'] ?? null, $from, $to);
                    $block['items'][$position]['body'] = $this->text($item['body'] ?? null, $from, $to);
                }

                $content['blocks'][$index] = $block;
            }

            if ($current->contains($draft->getKey())) {
                $content['base'] = $this->fingerprint($draft);
            }

            if ($content !== $draft->content) {
                $draft->content = $content;
                $draft->save();
            }
        }

        foreach (MenuItem::query()->get() as $item) {
            $this->menu->update($item, ['link' => $this->link($item->link, $from, $to)]);
        }

        $button = $this->settings->get('header_button_link');

        if (($new = $this->link($button, $from, $to)) !== $button) {
            $this->settings->save(['header_button_link' => $new]);
        }
    }

    private function fingerprint(EventPageDraft $draft): string
    {
        $live = EventBlock::query()->with('items')
            ->where('event_id', $draft->event_id)
            ->where('page', $draft->getRawOriginal('page'))
            ->ordered()->get();

        return $this->blocks->fingerprint($live);
    }

    private function link(?string $link, string $from, string $to): ?string
    {
        if ($link === null || preg_match('~^([^?#]*?)/?([?#].*)?$~s', $link, $parts) !== 1 || $parts[1] !== $from) {
            return $link;
        }

        return $to.($parts[2] ?? '');
    }

    private function text(?string $text, string $from, string $to): ?string
    {
        if ($text === null) {
            return null;
        }

        return preg_replace_callback(
            self::TEXT_LINK,
            fn (array $match) => $match[1].$this->link($match[2], $from, $to),
            $text,
        ) ?? $text;
    }
}
