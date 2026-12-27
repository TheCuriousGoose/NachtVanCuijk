<?php

namespace App\Http\Requests\Public;

use App\Models\Classroom;
use App\Models\Event;
use App\Rules\Recaptcha;
use App\Rules\SafePersonName;
use App\Services\Events\CurrentEventService;
use App\Services\Signups\SignupService;
use App\Support\Signups\SignupConfirmationSession;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class StoreSignupRequest extends FormRequest
{
    // These end up in the plain text mail.
    private const SINGLE_LINE = 'not_regex:/[\x00-\x1F\x7F]/';

    private const NAME_LENGTH = 80;

    private ?Event $event = null;

    private ?bool $repeat = null;

    public function authorize(): bool
    {
        return true;
    }

    public function currentEvent(): Event
    {
        return $this->event ??= $this->container->make(CurrentEventService::class)->active()
            ?? throw new HttpResponseException(to_route('signup.create'));
    }

    public function isRepeat(): bool
    {
        return $this->repeat ??= SignupConfirmationSession::repeats($this->session(), $this->currentEvent(), $this->fingerprint());
    }

    public function fingerprint(): string
    {
        $text = fn (string $field): string => is_scalar($value = $this->input($field)) ? (string) $value : '';

        return hash('sha256', (string) json_encode([
            $text('first_name'),
            $text('last_name'),
            $text('student_number'),
            mb_strtolower($text('email')),
            $text('visitor'),
            $text('snack_car'),
            $text('visitor') === '1' ? '' : $text('classroom_id'),
            $text('wants_updates'),
        ], JSON_INVALID_UTF8_SUBSTITUTE));
    }

    protected function prepareForValidation(): void
    {
        $this->currentEvent();
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        // Nothing is saved for a repeat, and a reCAPTCHA answer only passes once.
        if ($this->isRepeat()) {
            return [];
        }

        $name = ['bail', 'required', 'string', 'max:'.self::NAME_LENGTH, new SafePersonName];

        return [
            'first_name' => $name,
            'last_name' => $name,
            'student_number' => ['bail', 'required', 'string', 'max:50', self::SINGLE_LINE],
            'email' => ['bail', 'required', 'string', 'email', 'max:255', function (string $attribute, mixed $value, Closure $fail): void {
                if ($this->container->make(SignupService::class)->emailTaken($this->currentEvent(), $value)) {
                    $fail(SignupService::DUPLICATE_EMAIL);
                }
            }],
            'visitor' => ['required', Rule::in(['0', '1'])],
            'snack_car' => ['required', Rule::in(['0', '1'])],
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
            'first_name.required' => 'Vul je voornaam in',
            'first_name.max' => 'Je voornaam mag hooguit '.self::NAME_LENGTH.' tekens zijn',
            'last_name.required' => 'Vul je achternaam in',
            'last_name.max' => 'Je achternaam mag hooguit '.self::NAME_LENGTH.' tekens zijn',
            'student_number.required' => 'Vul je leerlingnummer of postcode in',
            'student_number.max' => 'Vul hooguit 50 tekens in',
            'student_number.not_regex' => 'Gebruik alleen gewone tekens, op één regel',
            'email.required' => 'Vul je e-mailadres in',
            'email.email' => 'Vul een geldig e-mailadres in',
            'email.max' => 'Vul een geldig e-mailadres in',
            'visitor.*' => 'Kies wat je komt doen',
            'snack_car.*' => 'Maak een keuze voor de frietkar',
            'classroom_id.required_if' => 'Kies een lokaal',
            'classroom_id.*' => 'Kies een lokaal uit de lijst',
        ];
    }
}
