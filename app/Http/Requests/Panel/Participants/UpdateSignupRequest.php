<?php

namespace App\Http\Requests\Panel\Participants;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateSignupRequest extends FormRequest
{
    private const FIELDS = ['is_present', 'has_paid_snack_car'];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'is_present' => ['required_without:has_paid_snack_car', 'boolean:strict'],
            'has_paid_snack_car' => ['required_without:is_present', 'boolean:strict'],
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                foreach (array_diff(array_keys($this->all()), self::FIELDS) as $field) {
                    $validator->errors()->add($field, 'Dit veld kan niet worden gewijzigd.');
                }
            },
        ];
    }
}
