<?php

namespace App\Http\Requests\Public;

use App\Enums\BlockPage;
use App\Enums\BlockType;
use App\Rules\Recaptcha;
use App\Services\Editions\CurrentEdition;
use Illuminate\Foundation\Http\FormRequest;

class StoreContactMessageRequest extends FormRequest
{
    /** No control characters: the name and address end up in mail headers. */
    private const SINGLE_LINE = 'not_regex:/[\x00-\x1F\x7F]/';

    /** The field people do not see and programs fill in. */
    public const TRAP = 'website';

    protected function getRedirectUrl(): string
    {
        return route('contact');
    }

    /** Without the form on the page there is nothing to post to. */
    public function authorize(): bool
    {
        $event = $this->container->make(CurrentEdition::class)->active();

        abort_unless($event === null || $event->blocks()
            ->forPage(BlockPage::Contact)
            ->visible()
            ->where('type', BlockType::ContactForm->value)
            ->exists(), 404);

        return true;
    }

    protected function prepareForValidation(): void
    {
        // A browser counts a line break as one character and sends two.
        if (is_string($message = $this->input('message'))) {
            $this->merge(['message' => str_replace("\r\n", "\n", $message)]);
        }
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['bail', 'required', 'string', 'max:100', self::SINGLE_LINE],
            'email' => ['bail', 'required', 'string', 'max:255', 'email', self::SINGLE_LINE],
            'message' => ['bail', 'required', 'string', 'max:5000'],
            'g-recaptcha-response' => [new Recaptcha],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'Vul je naam in.',
            'name.max' => 'Je naam mag hooguit 100 tekens zijn.',
            'name.not_regex' => 'Je naam mag alleen uit gewone tekens bestaan.',
            'email.required' => 'Vul je e-mailadres in.',
            'email.*' => 'Vul een geldig e-mailadres in.',
            'message.required' => 'Schrijf je bericht.',
            'message.max' => 'Je bericht mag hooguit 5000 tekens zijn.',
        ];
    }

    public function filledByProgram(): bool
    {
        return filled($this->input(self::TRAP));
    }

    /** @return array{name: string, email: string, message: string} */
    public function messageAttributes(): array
    {
        return $this->safe()->only(['name', 'email', 'message']);
    }
}
