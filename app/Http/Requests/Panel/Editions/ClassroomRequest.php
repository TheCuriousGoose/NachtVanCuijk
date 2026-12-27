<?php

namespace App\Http\Requests\Panel\Editions;

use App\Models\Classroom;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The classroom form. The input is trimmed by the framework before it gets here. */
class ClassroomRequest extends FormRequest
{
    public const NUMBER_TAKEN = 'Er bestaat al een klaslokaal met dit nummer.';

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'number' => [
                'bail', 'required', 'string', 'max:50',
                Rule::unique(Classroom::class, 'number')->ignore($this->route('classroom')),
            ],
            'capacity' => ['bail', 'required', 'integer', 'between:0,1000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['number.unique' => self::NUMBER_TAKEN];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'number' => 'lokaalnummer',
            'capacity' => 'capaciteit',
        ];
    }
}
