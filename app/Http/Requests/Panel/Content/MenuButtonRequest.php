<?php

namespace App\Http\Requests\Panel\Content;

use App\Http\Requests\Panel\Concerns\PicksMenuLink;
use Illuminate\Foundation\Http\FormRequest;

/** The purple button next to the menu. */
class MenuButtonRequest extends FormRequest
{
    use PicksMenuLink;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'enabled' => ['nullable', 'boolean'],
            'label' => ['required', 'string', 'max:30', 'not_regex:/[\x00-\x1f\x7f]/'],
        ] + $this->linkRules();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['label' => 'tekst op de knop'] + $this->linkAttributes();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return $this->linkMessages();
    }

    /** @return array<string, string> */
    public function settings(): array
    {
        return [
            'header_button_enabled' => $this->boolean('enabled') ? '1' : '0',
            'header_button_label' => $this->validated('label'),
            'header_button_link' => $this->link(),
        ];
    }
}
