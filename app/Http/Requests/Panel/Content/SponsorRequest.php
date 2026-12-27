<?php

namespace App\Http\Requests\Panel\Content;

use App\Http\Requests\Panel\Concerns\ValidatesImage;
use Illuminate\Foundation\Http\FormRequest;

class SponsorRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            // Only web addresses: the public page turns this into a link.
            'website_url' => ['bail', 'nullable', 'string', 'max:255', 'url:http,https'],
            'logo' => $this->imageRules(required: $this->route('sponsor') === null),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'website_url.url' => 'Vul een webadres in dat begint met http:// of https://.',
            ...$this->imageMessages('logo'),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['name' => 'naam', 'website_url' => 'website', 'logo' => 'logo'];
    }
}
