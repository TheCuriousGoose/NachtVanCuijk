<?php

namespace App\Http\Requests\Panel\Content;

use App\Models\Page;
use App\Services\Content\PageService;
use App\Support\Content\PageSlugGenerator;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $text = fn (mixed $value) => is_string($value) ? trim((string) preg_replace('/\s+/u', ' ', $value)) : $value;
        $slug = $this->input('slug');

        $this->merge([
            'title' => $text($this->input('title')),
            'description' => $text($this->input('description')),
            'slug' => is_string($slug) ? mb_strtolower(trim($slug, " \t/")) : $slug,
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $page = app(PageService::class)->findOrFail($this->route('page'));

        // The slug of a standard page is fixed, so it is not even read.
        return ($page instanceof Page ? ['slug' => ['required', 'string', $this->freeSlug($page)]] : []) + $this->textRules();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['title' => 'titel', 'slug' => 'adres', 'description' => 'omschrijving', 'start' => 'begin'];
    }

    /** @return array<string, array<int, string>> */
    protected function textRules(): array
    {
        $plain = 'not_regex:/[\x00-\x1f\x7f]/';

        return [
            'title' => ['required', 'string', 'max:100', $plain],
            'description' => ['nullable', 'string', 'max:300', $plain],
        ];
    }

    protected function freeSlug(?Page $for): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($for): void {
            $problem = PageSlugGenerator::problem((string) $value, $for);

            if ($problem !== null) {
                $fail($problem);
            }
        };
    }
}
