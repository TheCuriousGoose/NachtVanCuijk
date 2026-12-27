<?php

namespace App\Http\Requests\Panel\Content;

use App\Http\Requests\Panel\Concerns\ValidatesImage;
use Illuminate\Foundation\Http\FormRequest;

/** One photo for the draft of the visual editor. */
class EditorPhotoRequest extends FormRequest
{
    use ValidatesImage;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['photo' => $this->imageRules(true)];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return $this->imageMessages('photo');
    }
}
