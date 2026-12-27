<?php

namespace Database\Factories;

use App\Models\Sponsor;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Sponsor> */
class SponsorFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'logo_path' => 'images/sponsors/avm.png',
            'website_url' => fake()->url(),
        ];
    }
}
