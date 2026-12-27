<?php

namespace App\Http\Requests\Panel\Mail;

use App\Enums\MailingAudience;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class MailingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $edition = MailingAudience::Edition->value;

        return [
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:20000'],
            'button_label' => ['nullable', 'required_with:button_url', 'string', 'max:100'],
            'button_url' => ['nullable', 'required_with:button_label', 'string', 'max:2048', function (string $attribute, mixed $value, Closure $fail): void {
                $valid = $this->isPath($value)
                    ? preg_match('~^/[^\\\\\s\x00-\x1F]*$~', $value) === 1
                    : Validator::make(['url' => $value], ['url' => 'url:http,https'])->passes();

                if (! $valid) {
                    $fail('Vul een volledig adres in (https://...) of een pagina van de website, zoals /inschrijven.');
                }
            }],
            'audience' => ['required', Rule::enum(MailingAudience::class)],
            'event_id' => ['nullable', 'required_if:audience,'.$edition, 'integer', 'exists:events,id'],
            'exclude_current' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'subject' => 'onderwerp',
            'body' => 'tekst',
            'button_label' => 'knoptekst',
            'button_url' => 'knoplink',
            'audience' => 'doelgroep',
            'event_id' => 'editie',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'event_id.required_if' => 'Kies de editie waarvan je de inschrijvingen wilt mailen.',
            'button_label.required_with' => 'Vul ook een knoptekst in, of haal de link weg.',
            'button_url.required_with' => 'Vul ook een link in, of haal de knoptekst weg.',
        ];
    }

    /** @return array<string, mixed> The values for the mailing: an edition only belongs to the audience "edition". */
    public function mailing(): array
    {
        $data = $this->validated();

        return [
            'subject' => $data['subject'],
            'body' => $data['body'],
            'button_label' => $data['button_label'] ?? null,
            'button_url' => $this->absolute($data['button_url'] ?? null),
            'audience' => $data['audience'],
            'event_id' => $data['audience'] === MailingAudience::Edition->value ? (int) $data['event_id'] : null,
            'exclude_current' => $this->boolean('exclude_current'),
        ];
    }

    /** "//elsewhere.example" is another website. */
    private function isPath(mixed $value): bool
    {
        return is_string($value) && str_starts_with($value, '/') && ! str_starts_with($value, '//');
    }

    /** APP_URL, never the host of the request. */
    private function absolute(?string $link): ?string
    {
        return $this->isPath($link) ? rtrim((string) config('app.url'), '/').$link : $link;
    }
}
