<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

#[Signature('panel:user {username : The name used to log in to the panel}')]
#[Description('Create a user for the panel')]
class CreatePanelUser extends Command
{
    private const int MIN_PASSWORD_LENGTH = 12;

    public function handle(): int
    {
        $username = trim((string) $this->argument('username'));

        if (! $this->passes(['username' => $username], ['username' => ['required', 'max:255', 'unique:users']])) {
            return self::FAILURE;
        }

        $input = [
            'password' => (string) $this->secret('Wachtwoord (minimaal '.self::MIN_PASSWORD_LENGTH.' tekens)'),
            'password_confirmation' => (string) $this->secret('Herhaal het wachtwoord'),
        ];

        if (! $this->passes($input, ['password' => ['required', Password::min(self::MIN_PASSWORD_LENGTH), 'confirmed']])) {
            return self::FAILURE;
        }

        User::create(['name' => $username, 'username' => $username, 'password' => $input['password']]);

        $this->info("Gebruiker {$username} is aangemaakt.");

        return self::SUCCESS;
    }

    /**
     * Validates the input and prints the errors.
     *
     * @param  array<string, string>  $input
     * @param  array<string, array<int, mixed>>  $rules
     */
    private function passes(array $input, array $rules): bool
    {
        $validator = Validator::make($input, $rules, attributes: ['username' => 'gebruikersnaam', 'password' => 'wachtwoord']);

        foreach ($validator->errors()->all() as $error) {
            $this->error($error);
        }

        return $validator->errors()->isEmpty();
    }
}
