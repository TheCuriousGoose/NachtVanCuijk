<?php

namespace App\Http\Requests\Panel\Content;

use Illuminate\Foundation\Http\FormRequest;

/** The heading of a footer column, which may be empty. */
class MenuColumnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['heading' => ['nullable', 'string', 'max:40', 'not_regex:/[\x00-\x1f\x7f]/']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['heading' => 'kop'];
    }
}
