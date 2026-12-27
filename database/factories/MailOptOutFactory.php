<?php

namespace Database\Factories;

use App\Models\MailOptOut;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MailOptOut> */
class MailOptOutFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'email' => fake()->unique()->safeEmail(),
        ];
    }
}
