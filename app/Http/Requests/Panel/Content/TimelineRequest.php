<?php

namespace App\Http\Requests\Panel\Content;

use App\Http\Requests\Panel\Concerns\ValidatesImage;
use Illuminate\Foundation\Http\FormRequest;

class TimelineRequest extends FormRequest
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
            'happened_on' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before:2100-01-01'],
            'description' => ['nullable', 'string', 'max:5000'],
            'image' => $this->imageRules(required: false),
            'remove_image' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $date = 'Vul een geldige datum in.';

        return [
            'happened_on.date_format' => $date,
            'happened_on.after_or_equal' => $date,
            'happened_on.before' => $date,
            ...$this->imageMessages('image'),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['title' => 'titel', 'happened_on' => 'datum', 'description' => 'tekst', 'image' => 'foto'];
    }

    /** @return array<string, mixed> The columns of the item itself; a new image is handled apart. */
    public function itemAttributes(): array
    {
        $attributes = $this->safe()->only(['title', 'happened_on', 'description']);

        // Choosing a new photo wins over ticking "remove".
        if ($this->boolean('remove_image') && ! $this->hasFile('image')) {
            $attributes['image_path'] = null;
        }

        return $attributes;
    }
}
