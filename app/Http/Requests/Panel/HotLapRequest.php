<?php

namespace App\Http\Requests\Panel;

use App\Models\HotLap;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use InvalidArgumentException;

class HotLapRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $rules = [
            'name' => ['bail', 'required', 'string', 'max:255'],
            'time' => ['bail', 'required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                try {
                    HotLap::parse($value);
                } catch (InvalidArgumentException) {
                    $fail('Voer de rondetijd in als m:ss:ms, bijvoorbeeld 1:16:330.');
                }
            }],
        ];

        // The edition is chosen in the list and only needed when the lap is created.
        if ($this->routeIs('panel.hot-laps.store')) {
            $rules['event'] = ['bail', 'required', 'integer', 'exists:events,id'];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'Voer een naam in.',
            'time.required' => 'Voer een rondetijd in.',
        ];
    }
}
