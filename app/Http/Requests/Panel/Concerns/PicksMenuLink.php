<?php

namespace App\Http\Requests\Panel\Concerns;

use App\Rules\SafeLink;
use App\Support\Settings\MenuLink;
use Closure;
use Illuminate\Validation\Rule;

/**
 * Where a link goes: picked from the list ("target"), or "custom" with a typed path or address.
 */
trait PicksMenuLink
{
    /** @return array<string, array<int, mixed>> */
    protected function linkRules(): array
    {
        return [
            'target' => ['required', 'string', Rule::in([...array_keys(MenuLink::choices()), 'custom'])],
            'address' => ['nullable', 'required_if:target,custom', 'bail', 'string', 'max:2048', $this->typedAddress(...)],
        ];
    }

    /** @return array<string, string> */
    protected function linkAttributes(): array
    {
        return ['target' => 'waar de link heen gaat', 'address' => 'adres'];
    }

    /** @return array<string, string> */
    protected function linkMessages(): array
    {
        return ['address.required_if' => 'Vul het adres in, of kies hierboven een pagina.'];
    }

    /** The link as it is stored. */
    public function link(): string
    {
        $data = $this->validated();

        return $data['target'] === 'custom' ? (string) $data['address'] : $data['target'];
    }

    private function typedAddress(string $attribute, mixed $value, Closure $fail): void
    {
        // The field is ignored unless it is the chosen way.
        if ($this->input('target') !== 'custom') {
            return;
        }

        if (! is_string($value) || ! SafeLink::allows($value)) {
            $fail('Vul een adres in dat begint met / (een pagina van deze site, bijvoorbeeld '.route('signup.create', absolute: false).'), https:// of mailto:.');
        } elseif (str_starts_with($value, '/') && ! MenuLink::pathExists($value)) {
            $fail('Deze pagina bestaat niet op de website. Kies er een uit de lijst of controleer het adres.');
        }
    }
}
