<?php

namespace App\Http\Requests\Panel\System;

use App\Rules\SocialUrl;
use App\Services\Settings\SiteSettings;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/** Instellingen > Algemeen. Empty optional fields mean: nothing, not the built-in value. */
class SettingsRequest extends FormRequest
{
    private const MAX_ADDRESSES = 10;

    /** Names and addresses end up in mail headers, so no line breaks or other control characters. */
    private const ONE_LINE = 'not_regex:/[\x00-\x1f\x7f]/';

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'organisation_name' => ['required', 'string', 'max:100', self::ONE_LINE],
            'location_name' => ['required', 'string', 'max:255', self::ONE_LINE],
            'location_address' => ['required', 'string', 'max:255', self::ONE_LINE],
            'contact_addresses' => ['nullable', 'string', 'max:1000', $this->addressList(...)],
            'public_email' => ['nullable', 'string', 'max:255', 'email', self::ONE_LINE],
            'sender_name' => ['required', 'string', 'max:100', self::ONE_LINE],
            'reply_to_address' => ['nullable', 'string', 'max:255', 'email', self::ONE_LINE],
            'discord_url' => ['nullable', 'bail', 'string', 'max:255', new SocialUrl(['discord.gg', 'discord.com'])],
            'instagram_url' => ['nullable', 'bail', 'string', 'max:255', new SocialUrl(['instagram.com'])],
            'facebook_url' => ['nullable', 'bail', 'string', 'max:255', new SocialUrl(['facebook.com', 'fb.com', 'fb.me'])],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'organisation_name' => 'naam',
            'location_name' => 'locatie',
            'location_address' => 'adres',
            'contact_addresses' => 'e-mailadressen voor berichten',
            'public_email' => 'e-mailadres in mails',
            'sender_name' => 'afzendernaam',
            'reply_to_address' => 'antwoordadres',
            'discord_url' => 'Discord',
            'instagram_url' => 'Instagram',
            'facebook_url' => 'Facebook',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['*.not_regex' => 'Vul dit in op een regel, zonder bijzondere tekens.'];
    }

    /** @return array<string, string> every setting of the form, the addresses one per line */
    public function settings(): array
    {
        $data = $this->validated();
        $values = [];

        foreach (array_keys($this->rules()) as $key) {
            $values[$key] = (string) ($data[$key] ?? '');
        }

        $values['contact_addresses'] = implode("\n", SiteSettings::addresses($values['contact_addresses']));

        return $values;
    }

    private function addressList(string $attribute, mixed $value, Closure $fail): void
    {
        $addresses = SiteSettings::addresses(is_string($value) ? $value : '');

        if (count($addresses) > self::MAX_ADDRESSES) {
            $fail('Vul hoogstens '.self::MAX_ADDRESSES.' e-mailadressen in.');

            return;
        }

        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE) === false) {
                $fail("{$address} is geen geldig e-mailadres. Zet elk adres op een eigen regel.");

                return;
            }
        }
    }
}
