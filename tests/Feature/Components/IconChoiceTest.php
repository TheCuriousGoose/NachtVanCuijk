<?php

namespace Tests\Feature\Components;

use App\Enums\BlockIcon;
use Illuminate\Validation\Rule;

class IconChoiceTest extends ComponentTestCase
{
    public function test_stored_drawings_stay_valid_and_every_value_fits_the_column(): void
    {
        foreach (['controller', 'headset', 'friet', 'toetsen', 'blik', 'muis'] as $value) {
            $this->assertNull(BlockIcon::from($value)->symbol());
            $this->assertSame('Tekeningen', BlockIcon::from($value)->group());
        }

        foreach (BlockIcon::cases() as $icon) {
            $this->assertLessThanOrEqual(20, strlen($icon->value));
        }
    }

    public function test_every_choice_can_be_drawn(): void
    {
        foreach (BlockIcon::cases() as $icon) {
            if ($icon->symbol() === null) {
                $this->assertFileExists(public_path($icon->path()));
            } else {
                $this->assertSame('Pictogrammen', $icon->group());
                $this->assertStringStartsWith('data:image/svg+xml,%3Csvg', $icon->url());
            }
        }
    }

    public function test_the_server_accepts_only_the_offered_choices(): void
    {
        $rules = ['icon' => ['nullable', Rule::enum(BlockIcon::class)]];

        $this->assertTrue(validator(['icon' => 'line-prize'], $rules)->passes());
        $this->assertTrue(validator(['icon' => 'line-bomb'], $rules)->fails());
        $this->assertTrue(validator(['icon' => 'plus'], $rules)->fails());
    }
}
