<?php

namespace App\Http\Requests\Panel\Participants;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class CompetitionFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'event' => ['nullable', 'bail', 'integer', 'exists:events,id'],
            'game' => ['nullable', 'bail', 'integer'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            redirect()->route('panel.competitions.index')->withErrors([
                'filters' => 'Een filter is ongeldig en is niet toegepast.',
            ]),
        );
    }
}
