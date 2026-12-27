<?php

namespace App\Http\Requests\Panel\Mail;

use App\Enums\MailingAudience;
use Illuminate\Foundation\Http\FormRequest;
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
            'button_url' => ['nullable', 'required_with:button_label', 'string', 'url:http,https', 'max:2048'],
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
            'event_id.required_if' => 'Kies de editie waarvan je de aanmeldingen wilt mailen.',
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
            'button_url' => $data['button_url'] ?? null,
            'audience' => $data['audience'],
            'event_id' => $data['audience'] === MailingAudience::Edition->value ? (int) $data['event_id'] : null,
            'exclude_current' => $this->boolean('exclude_current'),
        ];
    }
}
