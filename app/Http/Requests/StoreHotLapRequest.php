<?php

namespace App\Http\Requests;

use App\Models\Event;
use App\Models\HotLap;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use InvalidArgumentException;

class StoreHotLapRequest extends FormRequest
{
    private ?Event $event = null;

    public function authorize(): bool
    {
        return true;
    }

    public function currentEvent(): Event
    {
        // Lap times belong to an edition; without one the page shows no form.
        return $this->event ??= Event::current()
            ?? throw new HttpResponseException(to_route('hot-laps.index'));
    }

    protected function prepareForValidation(): void
    {
        $this->currentEvent();
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'time' => ['bail', 'required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                try {
                    $milliseconds = HotLap::parse($value);
                } catch (InvalidArgumentException) {
                    $milliseconds = 0;
                }

                if ($milliseconds === 0) {
                    $fail('Voer de rondetijd in als m:ss:ms, bijvoorbeeld 1:16:330.');
                }
            }],
        ];
    }
}
