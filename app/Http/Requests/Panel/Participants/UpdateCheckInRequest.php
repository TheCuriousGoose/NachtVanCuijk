<?php

namespace App\Http\Requests\Panel\Participants;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCheckInRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'is_present' => ['required_without:has_paid_snack_car', 'prohibits:has_paid_snack_car', 'boolean'],
            'has_paid_snack_car' => ['required_without:is_present', 'boolean'],
            'q' => ['nullable', 'string', 'max:100'],
        ];
    }

    /** @return array{0: 'is_present'|'has_paid_snack_car', 1: bool} */
    public function mark(): array
    {
        $field = $this->has('is_present') ? 'is_present' : 'has_paid_snack_car';

        return [$field, $this->boolean($field)];
    }
}
