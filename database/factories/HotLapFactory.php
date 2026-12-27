<?php

namespace Database\Factories;

use App\Models\Event;
use App\Models\HotLap;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<HotLap> */
class HotLapFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'event_id' => Event::factory(),
            'name' => fake()->name(),
            'lap_time_ms' => fake()->numberBetween(60_000, 180_000),
        ];
    }
}
