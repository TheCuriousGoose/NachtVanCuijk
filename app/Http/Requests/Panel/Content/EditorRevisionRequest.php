<?php

namespace App\Http\Requests\Panel\Content;

use Illuminate\Foundation\Http\FormRequest;

/** Publishing or discarding what the editor last saw. */
class EditorRevisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return ['revision' => ['required', 'integer', 'min:0']];
    }
}
