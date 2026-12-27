<?php

namespace App\Http\Requests\Panel;

use App\Http\Requests\Panel\Concerns\ValidatesImage;
use Illuminate\Foundation\Http\FormRequest;

class CompetitionGameRequest extends FormRequest
{
    use ValidatesImage;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            // A new game needs an image; an existing one keeps its image when none is chosen.
            'image' => $this->imageRules(required: $this->route('game') === null),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return $this->imageMessages('image');
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['title' => 'titel', 'image' => 'afbeelding'];
    }
}
