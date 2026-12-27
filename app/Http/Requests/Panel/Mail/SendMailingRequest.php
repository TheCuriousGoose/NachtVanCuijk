<?php

namespace App\Http\Requests\Panel\Mail;

use Illuminate\Foundation\Http\FormRequest;

/** The confirmation step: what the page showed, and the number the organiser typed over. */
class SendMailingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'count' => ['required', 'integer', 'min:0'],
            'content' => ['required', 'string', 'max:64'],
            'confirmation' => ['required', 'string', 'max:20'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['confirmation.required' => 'Typ het aantal ontvangers om te bevestigen.'];
    }
}
