<?php

namespace App\Http\Requests\Panel\Editions;

use App\Models\CompetitionGame;
use App\Models\Event;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** The edition form. There is no is_active rule on purpose: only activating an edition changes it. */
class EventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Accepts a price with a comma ("7,50") as well as with a point. Only the validated data is
     * changed, so a form that comes back still shows what was typed.
     *
     * @return array<string, mixed>
     */
    public function validationData(): array
    {
        $data = parent::validationData();

        if (is_string($data['snack_car_price'] ?? null)) {
            $data['snack_car_price'] = str_replace(',', '.', $data['snack_car_price']);
        }

        return $data;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'starts_at' => ['bail', 'required', 'date_format:Y-m-d\TH:i', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
            'snack_car_price' => ['bail', 'required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999.99'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'location_name' => ['nullable', 'string', 'max:255'],
            'location_address' => ['nullable', 'string', 'max:255'],
            // Only the form of a new edition has this: "default" or an edition.
            'copy_pages_from' => ['nullable', 'bail', 'string', 'regex:/^(default|[0-9]{1,9})$/', function (string $attribute, string $value, Closure $fail): void {
                if ($value !== 'default' && ! Event::query()->whereKey((int) $value)->exists()) {
                    $fail('Deze editie bestaat niet meer. Kies een andere.');
                }
            }],
            'games' => ['array'],
            'games.*' => ['bail', 'integer', 'distinct', Rule::exists(CompetitionGame::class, 'id')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $date = 'Vul een geldige datum en tijd in.';
        $price = 'Vul een bedrag in van 0 of hoger met hooguit twee decimalen, bijvoorbeeld 7,50.';

        return [
            'starts_at.date_format' => $date,
            'starts_at.after_or_equal' => $date,
            'starts_at.before' => $date,
            'snack_car_price.numeric' => $price,
            'snack_car_price.decimal' => $price,
            'snack_car_price.min' => $price,
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'starts_at' => 'datum en tijd',
            'snack_car_price' => 'prijs van de frietkar',
            'games.*' => 'game',
            'end_time' => 'eindtijd',
            'location_name' => 'locatie',
            'location_address' => 'adres',
        ];
    }

    /** @return array<string, mixed> The columns of the event itself. */
    public function eventAttributes(): array
    {
        $attributes = $this->safe()->only(['name', 'starts_at', 'snack_car_price', 'location_name', 'location_address']);
        $data = $this->validated();

        // The end is a time of day: the first one after the start, usually the next morning.
        if (array_key_exists('end_time', $data)) {
            $attributes['ends_at'] = null;

            if (filled($data['end_time'])) {
                $start = Carbon::parse($data['starts_at']);
                $end = $start->copy()->setTimeFromTimeString($data['end_time']);
                $attributes['ends_at'] = $end->lessThanOrEqualTo($start) ? $end->addDay() : $end;
            }
        }

        return $attributes;
    }

    /** @return list<int> */
    public function gameIds(): array
    {
        return array_map('intval', array_values($this->validated('games', [])));
    }
}
