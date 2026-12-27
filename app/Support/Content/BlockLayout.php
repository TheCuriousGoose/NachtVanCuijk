<?php

namespace App\Support\Content;

use App\Enums\BlockType;
use App\Models\EventBlock;

final class BlockLayout
{
    private const HEADING = [
        BlockType::TextImage, BlockType::LongText, BlockType::ContactForm,
        BlockType::SignupForm, BlockType::ConfirmationSummary, BlockType::CompetitionForm,
    ];

    /**
     * @param  iterable<EventBlock>  $blocks
     * @return array{headed: bool, overlay: bool, blocks: list<array{string, bool}>}
     */
    public static function of(iterable $blocks): array
    {
        $first = collect($blocks)->first(fn (EventBlock $block) => $block->is_visible);
        $hero = $first?->type === BlockType::Hero;
        $headed = $hero || (in_array($first?->type, self::HEADING, true) && filled($first->title));
        $stories = 0;
        $placed = [];

        foreach ($blocks as $block) {
            $reverse = false;

            if ($block->is_visible && $block->type === BlockType::TextImage && $block->image_path !== null) {
                $reverse = $stories % 2 === 1;
                $stories++;
            }

            $placed[] = [$headed && $block === $first ? 'h1' : 'h2', $reverse];
        }

        return ['headed' => $headed, 'overlay' => $hero && $first->image() !== null, 'blocks' => $placed];
    }
}
