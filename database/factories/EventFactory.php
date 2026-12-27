<?php

namespace Database\Factories;

use App\Models\Event;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Event> */
class EventFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => 'Nacht van Cuijk',
            'starts_at' => now()->addMonth()->setTime(17, 0),
            'snack_car_price' => 7.50,
            'is_active' => false,
            'signups_open' => true,
        ];
    }

    public function active(): static
    {
        return $this->state(['is_active' => true]);
    }

    /** Nobody new can sign up for this edition. */
    public function closed(): static
    {
        return $this->state(['signups_open' => false]);
    }
}
