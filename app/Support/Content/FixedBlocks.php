<?php

namespace App\Support\Content;

use App\Enums\BlockPage;
use App\Enums\BlockType;

/** Which types are fixed on their page (see BlockType::isFixed), in one place that tests can replace. */
class FixedBlocks
{
    public function isFixed(BlockType $type): bool
    {
        return $type->isFixed();
    }

    /** @return list<BlockType> the types this page must have */
    public function on(BlockPage $page): array
    {
        return array_values(array_filter(BlockType::cases(), fn (BlockType $type) => $this->isFixed($type) && $type->allowedOn($page)));
    }
}
