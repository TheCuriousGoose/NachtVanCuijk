<?php

namespace App\Http\Requests\Panel\Participants;

use App\Models\Signup;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCompetitionEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'signup_id' => ['bail', 'required', 'integer', Rule::exists(Signup::class, 'id')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['signup_id.*' => 'Kies iemand uit de lijst.'];
    }

    public function signup(): Signup
    {
        return Signup::query()->with('event')->findOrFail((int) $this->validated('signup_id'));
    }
}
