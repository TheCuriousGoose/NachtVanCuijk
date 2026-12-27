<?php

namespace Database\Factories;

use App\Models\CompetitionGame;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CompetitionGame> */
class CompetitionGameFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'title' => fake()->unique()->words(2, true),
            'image_path' => 'images/CompetitionGames/csgo.png',
        ];
    }
}
