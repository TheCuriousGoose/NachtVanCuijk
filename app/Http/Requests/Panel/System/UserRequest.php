<?php

namespace App\Http\Requests\Panel\System;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A new panel user. Adding a user needs the current password of the logged in user. */
class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['bail', 'required', 'string', 'max:255'],
            'username' => ['bail', 'required', 'string', 'max:255', Rule::unique(User::class, 'username')],
            'password' => ['bail', 'required', 'string', 'min:12', 'confirmed'],
            'current_password' => ['required', 'current_password'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'Voer een naam in.',
            'username.required' => 'Voer een gebruikersnaam in.',
            'username.unique' => 'Er bestaat al een gebruiker met deze gebruikersnaam.',
            'password.required' => 'Voer een wachtwoord in.',
            'password.min' => 'Het wachtwoord moet minimaal 12 tekens lang zijn.',
            'password.confirmed' => 'De wachtwoorden komen niet overeen.',
            'current_password.required' => 'Voer je eigen huidige wachtwoord in.',
            'current_password.current_password' => 'Je huidige wachtwoord klopt niet.',
        ];
    }
}
