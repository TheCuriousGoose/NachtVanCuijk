<?php

namespace App\Http\Requests\Panel\Content;

use App\Models\Page;
use App\Services\Content\PageService;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StorePageRequest extends UpdatePageRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        // The form fills in the slug of the title by itself; when taken it gets a number.
        if (is_string($this->input('title')) && $this->input('slug') === Str::slug($this->input('title'))) {
            $this->merge(['slug' => null]);
        }
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $copies = app(PageService::class)->customPages()->map(fn (Page $page) => $page->key())->all();

        return [
            'slug' => ['nullable', 'string', $this->freeSlug(null)],
            'start' => ['nullable', 'string', Rule::in($copies)],
            'menu' => ['nullable', 'boolean'],
            'footer' => ['nullable', 'boolean'],
        ] + $this->textRules();
    }
}
