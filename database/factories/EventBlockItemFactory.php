<?php

namespace Database\Factories;

use App\Models\EventBlock;
use App\Models\EventBlockItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<EventBlockItem> */
class EventBlockItemFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'event_block_id' => EventBlock::factory()->facts(),
            'position' => 1,
            'title' => fake()->words(2, true),
            'body' => fake()->sentence(),
        ];
    }
}
