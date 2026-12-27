<?php

namespace Database\Factories;

use App\Models\TimelineItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TimelineItem> */
class TimelineItemFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(3),
            'happened_on' => fake()->dateTimeBetween('-5 years')->format('Y-m-d'),
            'description' => fake()->paragraph(),
            'image_path' => null,
        ];
    }
}
