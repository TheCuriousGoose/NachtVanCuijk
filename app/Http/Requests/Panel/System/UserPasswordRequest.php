<?php

namespace App\Http\Requests\Panel\System;

use Illuminate\Foundation\Http\FormRequest;

/** Changing a user's password needs the current password of the logged in user. Never flashed back. */
class UserPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'password' => ['bail', 'required', 'string', 'min:12', 'confirmed'],
            'current_password' => ['required', 'current_password'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'password.required' => 'Voer een nieuw wachtwoord in.',
            'password.min' => 'Het wachtwoord moet minimaal 12 tekens lang zijn.',
            'password.confirmed' => 'De wachtwoorden komen niet overeen.',
            'current_password.required' => 'Voer je eigen huidige wachtwoord in.',
            'current_password.current_password' => 'Je huidige wachtwoord klopt niet.',
        ];
    }
}
