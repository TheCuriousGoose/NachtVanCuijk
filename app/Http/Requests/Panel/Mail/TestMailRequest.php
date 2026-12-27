<?php

namespace App\Http\Requests\Panel\Mail;

use Illuminate\Foundation\Http\FormRequest;

/** The address a test mail goes to. */
class TestMailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['email' => ['required', 'string', 'email', 'max:255']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['email' => 'e-mailadres'];
    }
}
