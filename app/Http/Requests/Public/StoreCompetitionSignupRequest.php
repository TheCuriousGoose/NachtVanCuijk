<?php

namespace App\Http\Requests\Public;

use App\Models\Event;
use App\Models\Signup;
use App\Rules\Recaptcha;
use App\Services\Editions\CurrentEdition;
use App\Services\Settings\SiteSettings;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class StoreCompetitionSignupRequest extends FormRequest
{
    private ?Event $event = null;

    private ?Signup $signup = null;

    public function authorize(): bool
    {
        return true;
    }

    /** The signup of the current edition that belongs to the submitted address. */
    public function signup(): Signup
    {
        return $this->signup;
    }

    protected function prepareForValidation(): void
    {
        // Without an edition there are no competitions; the page says so.
        $this->event = $this->container->make(CurrentEdition::class)->active()
            ?? throw new HttpResponseException(to_route('competitions.create'));
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'email' => ['bail', 'required', 'string', 'email', 'max:255', function (string $attribute, mixed $value, Closure $fail): void {
                $this->signup = $this->event->signups()
                    ->whereRaw('lower(email) = ?', [mb_strtolower($value)])
                    ->orderBy('id')
                    ->first();

                if ($this->signup === null) {
                    $organisation = app(SiteSettings::class)->organisationName();
                    $fail("Meld je eerst aan voor {$organisation} voordat je jezelf aanmeldt voor een competitie");
                }
            }],
            'games' => ['bail', 'required', 'array'],
            // Only games of the current edition can be chosen.
            'games.*' => ['bail', 'integer', Rule::in($this->event->competitionGames()->pluck('competition_games.id')->all())],
            'g-recaptcha-response' => [new Recaptcha],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'email.required' => 'Voer je email in',
            'email.email' => 'Voer een geldig Email adres in',
            'games.required' => 'Selecteer minimaal 1 game',
            'games.array' => 'Selecteer minimaal 1 game',
            'games.*' => 'Deze game hoort niet bij deze editie',
        ];
    }
}
