<?php

namespace Database\Factories;

use App\Models\Classroom;
use App\Models\Event;
use App\Models\Signup;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Signup> */
class SignupFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'event_id' => Event::factory(),
            'classroom_id' => Classroom::factory(),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'student_number' => fake()->numerify('######'),
            'email' => fake()->unique()->safeEmail(),
            'is_visitor' => false,
            'wants_snack_car' => fake()->boolean(),
            'is_present' => false,
            'has_paid_snack_car' => false,
        ];
    }

    /** Visitors only come to look and have no classroom. */
    public function visitor(): static
    {
        return $this->state(['is_visitor' => true, 'classroom_id' => null]);
    }
}
