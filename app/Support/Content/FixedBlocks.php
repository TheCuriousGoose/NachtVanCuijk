<?php

namespace App\Support\Content;

use App\Enums\BlockType;

class FixedBlocks
{
    public function isFixed(BlockType $type): bool
    {
        return $type->isFixed();
    }

    /** @return list<BlockType> */
    public function on(SitePage $page): array
    {
        return array_values(array_filter(BlockType::cases(), fn (BlockType $type) => $this->isFixed($type) && $type->allowedOn($page)));
    }
}
