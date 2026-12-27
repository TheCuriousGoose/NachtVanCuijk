<?php

namespace App\Http\Requests\Public;

use App\Models\Classroom;
use App\Models\Event;
use App\Rules\Recaptcha;
use App\Services\Editions\CurrentEdition;
use App\Services\Participants\Signups;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class StoreSignupRequest extends FormRequest
{
    /** No control characters: names end up in the plain text mail. */
    private const SINGLE_LINE = 'not_regex:/[\x00-\x1F\x7F]/';

    private ?Event $event = null;

    public function authorize(): bool
    {
        return true;
    }

    public function currentEvent(): Event
    {
        // Without an edition there is nothing to sign up for; the form page says so.
        return $this->event ??= $this->container->make(CurrentEdition::class)->active()
            ?? throw new HttpResponseException(to_route('signup.create'));
    }

    protected function prepareForValidation(): void
    {
        $this->currentEvent();
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'first_name' => ['bail', 'required', 'string', 'max:255', self::SINGLE_LINE],
            'last_name' => ['bail', 'required', 'string', 'max:255', self::SINGLE_LINE],
            'student_number' => ['bail', 'required', 'string', 'max:50', self::SINGLE_LINE],
            'email' => ['bail', 'required', 'string', 'email', 'max:255', function (string $attribute, mixed $value, Closure $fail): void {
                if ($this->container->make(Signups::class)->emailTaken($this->currentEvent(), $value)) {
                    $fail(Signups::DUPLICATE_EMAIL);
                }
            }],
            'visitor' => ['required', Rule::in(['0', '1'])],
            'snack_car' => ['required', Rule::in(['0', '1'])],
            // Optional and unticked by default; a browser sends "on" for a checkbox without a value.
            'wants_updates' => ['nullable', Rule::in(['0', '1', 'on'])],
            'classroom_id' => [
                'bail', 'exclude_if:visitor,1', 'required_if:visitor,0', 'nullable', 'integer',
                Rule::exists(Classroom::class, 'id'),
            ],
            'g-recaptcha-response' => [new Recaptcha],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'first_name.required' => 'Voer aub je voornaam in',
            'last_name.required' => 'Voer aub je achternaam in',
            'student_number.required' => 'Voer je studenten nummer of postcode in',
            'email.required' => 'Voer je email in',
            'email.email' => 'Voer een geldig Email adres in',
            'visitor.*' => 'Voer in of je een bezoeker bent of niet',
            'snack_car.*' => 'Maak een keuze voor de frietkar',
            'classroom_id.required_if' => 'Kies een lokaal',
            'classroom_id.*' => 'Kies een lokaal uit de lijst',
        ];
    }
}
