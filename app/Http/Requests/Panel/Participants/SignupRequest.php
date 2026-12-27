<?php

namespace App\Http\Requests\Panel\Participants;

use App\Models\Classroom;
use App\Models\CompetitionGame;
use App\Models\Event;
use App\Models\Signup;
use App\Services\Participants\Signups;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SignupRequest extends FormRequest
{
    /** Names end up in plain text mails. */
    private const SINGLE_LINE = 'not_regex:/[\x00-\x1F\x7F]/';

    private ?Event $edition = null;

    private bool $resolved = false;

    public function authorize(): bool
    {
        return true;
    }

    public function edition(): ?Event
    {
        if (! $this->resolved) {
            $this->resolved = true;
            $signup = $this->route('signup');

            $this->edition = $signup instanceof Signup
                ? $signup->event
                : SignupFilterRequest::editionOf($this);
        }

        return $this->edition;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $signup = $this->route('signup');
        $ignore = $signup instanceof Signup ? $signup->getKey() : null;
        $edition = $this->edition();

        return [
            'first_name' => ['bail', 'required', 'string', 'max:255', self::SINGLE_LINE],
            'last_name' => ['bail', 'required', 'string', 'max:255', self::SINGLE_LINE],
            'student_number' => ['bail', 'required', 'string', 'max:50', self::SINGLE_LINE],
            'email' => [
                'bail', 'required', 'string', 'email', 'max:255',
                function (string $attribute, mixed $value, Closure $fail) use ($edition, $ignore, $signup): void {
                    // Imported data holds duplicates: an unchanged address is not a new one.
                    if ($signup instanceof Signup && mb_strtolower((string) $signup->email) === mb_strtolower((string) $value)) {
                        return;
                    }

                    // lower() keeps sqlite case-insensitive like the production databases.
                    $taken = Signup::query()
                        ->where('event_id', $edition?->getKey())
                        ->whereRaw('lower(email) = ?', [mb_strtolower((string) $value)])
                        ->when($ignore, fn ($query) => $query->whereKeyNot($ignore))
                        ->exists();

                    if ($taken) {
                        $fail(Signups::DUPLICATE_EMAIL);
                    }
                },
            ],
            'visitor' => ['required', Rule::in(['0', '1'])],
            'snack_car' => ['required', Rule::in(['0', '1'])],
            'classroom_id' => [
                'bail', 'exclude_if:visitor,1', 'required_if:visitor,0', 'nullable', 'integer',
                Rule::exists(Classroom::class, 'id'),
            ],
            'is_present' => ['sometimes', 'boolean'],
            'has_paid_snack_car' => ['sometimes', 'boolean'],
            'override_full' => ['sometimes', 'boolean'],
            // The form sends "games" empty when every box is off; without the field the entries stay.
            'games' => ['sometimes', 'nullable', 'array'],
            'games.*' => ['bail', 'integer', Rule::in($this->games($edition))],
        ];
    }

    /** @return array<int, int> */
    private function games(?Event $event): array
    {
        return $event ? CompetitionGame::query()->ofEdition($event)->pluck('id')->all() : [];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'first_name.required' => 'Voer een voornaam in.',
            'last_name.required' => 'Voer een achternaam in.',
            'student_number.required' => 'Voer een leerlingnummer of postcode in.',
            'email.required' => 'Voer een e-mailadres in.',
            'email.email' => 'Voer een geldig e-mailadres in.',
            'visitor.*' => 'Kies of het een bezoeker is.',
            'snack_car.*' => 'Maak een keuze voor de frietkar.',
            'classroom_id.required_if' => 'Kies een lokaal voor een deelnemer.',
            'classroom_id.*' => 'Kies een lokaal uit de lijst.',
            'games.*' => 'Deze game hoort niet bij deze editie.',
        ];
    }
}
