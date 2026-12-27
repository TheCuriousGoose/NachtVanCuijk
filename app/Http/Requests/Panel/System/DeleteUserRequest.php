<?php

namespace App\Http\Requests\Panel\System;

use Illuminate\Foundation\Http\FormRequest;

/** Deleting a user needs the current password of the logged in user. */
class DeleteUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'current_password'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'current_password.required' => 'Voer je eigen huidige wachtwoord in.',
            'current_password.current_password' => 'Je huidige wachtwoord klopt niet.',
        ];
    }
}
