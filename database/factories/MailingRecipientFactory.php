<?php

namespace Database\Factories;

use App\Models\Mailing;
use App\Models\MailingRecipient;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MailingRecipient> */
class MailingRecipientFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'mailing_id' => Mailing::factory(),
            'email' => fake()->unique()->safeEmail(),
            'first_name' => fake()->firstName(),
        ];
    }
}
