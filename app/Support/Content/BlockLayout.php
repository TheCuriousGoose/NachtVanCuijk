<?php

namespace App\Support\Content;

use App\Enums\BlockType;
use App\Models\EventBlock;

/**
 * What the place of a block among the others decides: the one main heading of the page, the side of
 * the photo of a story and whether the header lies over a photo. Hidden blocks, which only the
 * visual editor shows, do not count.
 */
final class BlockLayout
{
    /** The types whose title can be the main heading when they come first. */
    private const HEADING = [
        BlockType::TextImage, BlockType::LongText, BlockType::ContactForm,
        BlockType::SignupForm, BlockType::ConfirmationSummary, BlockType::CompetitionForm,
    ];

    /**
     * @param  iterable<EventBlock>  $blocks  in page order
     * @return array{headed: bool, overlay: bool, blocks: list<array{string, bool}>} per block the tag of its heading and whether it is reversed
     */
    public static function of(iterable $blocks): array
    {
        $first = collect($blocks)->first(fn (EventBlock $block) => $block->is_visible);
        $hero = $first?->type === BlockType::Hero;
        // The page needs one main heading: the hero's title, else that of a first text or form block.
        $headed = $hero || (in_array($first?->type, self::HEADING, true) && filled($first->title));
        // Several photo stories switch sides.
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
