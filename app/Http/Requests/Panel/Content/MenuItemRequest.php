<?php

namespace App\Http\Requests\Panel\Content;

use App\Http\Requests\Panel\Concerns\PicksMenuLink;
use App\Models\MenuColumn;
use App\Models\MenuItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MenuItemRequest extends FormRequest
{
    use PicksMenuLink;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $rules = ['label' => ['required', 'string', 'max:30', 'not_regex:/[\x00-\x1f\x7f]/']] + $this->linkRules();

        if ($this->isMethod('post')) {
            $rules['menu'] = ['required', Rule::in([MenuItem::HEADER, MenuItem::FOOTER])];
            $rules['column'] = ['nullable', 'required_if:menu,'.MenuItem::FOOTER, 'integer', 'exists:menu_columns,id'];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['label' => 'tekst', 'column' => 'kolom'] + $this->linkAttributes();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return $this->linkMessages();
    }

    public function column(): ?MenuColumn
    {
        return $this->validated('menu') === MenuItem::FOOTER ? MenuColumn::query()->findOrFail($this->validated('column')) : null;
    }
}
