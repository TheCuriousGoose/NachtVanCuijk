<?php

namespace Tests\Feature\Panel\Content;

use App\Enums\BlockType;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Change the fixtures only when the public design changes. */
class PublicHtmlUnchangedTest extends TestCase
{
    /** @return array<string, array{BlockType}> */
    public static function types(): array
    {
        $types = array_values(array_filter(BlockType::cases(), fn (BlockType $type) => ! in_array($type, [
            BlockType::SignupForm, BlockType::ConfirmationSummary, BlockType::CompetitionForm, BlockType::LongText,
        ], true)));

        return array_combine(array_map(fn (BlockType $type) => $type->value, $types), array_map(fn (BlockType $type) => [$type], $types));
    }

    #[DataProvider('types')]
    public function test_public_html_is_what_it_was(BlockType $type): void
    {
        $fixture = __DIR__."/fixtures/public/{$type->value}.html";

        $this->assertSame(str_replace("\r\n", "\n", file_get_contents($fixture)), BlockSamples::document($type));
    }
}
