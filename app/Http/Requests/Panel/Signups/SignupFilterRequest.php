<?php

namespace App\Http\Requests\Panel\Signups;

use App\Models\Event;
use App\Services\Events\CurrentEventService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator as ValidatorFacade;

class SignupFilterRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public static function filterRules(): array
    {
        $flag = ['nullable', 'bail', 'string', 'in:0,1'];

        return [
            'event' => ['nullable', 'bail', 'integer', 'exists:events,id'],
            'visitor' => $flag,
            'present' => $flag,
            'snack_car' => $flag,
            'snack_car_paid' => $flag,
            'confirmation' => ['nullable', 'bail', 'string', 'in:sent,failed,none'],
            'classroom_id' => ['nullable', 'bail', 'integer', 'exists:classrooms,id'],
            'search' => ['nullable', 'bail', 'string', 'max:100'],
        ];
    }

    /**
     * Only known filter keys survive, so no free redirect url is ever built from input.
     *
     * @return array<string, string|int>
     */
    public static function listFilters(Request $request): array
    {
        $rules = ['return' => ['array']];

        foreach (self::filterRules() as $key => $keyRules) {
            $rules['return.'.$key] = $keyRules;
        }

        $validated = ValidatorFacade::make(['return' => $request->input('return', [])], $rules)->validate();

        return array_filter($validated['return'] ?? [], fn ($value) => $value !== null && $value !== '');
    }

    /** @return array<string, string|int> */
    public static function returnFilters(Request $request, ?Event $event): array
    {
        return array_filter(
            self::listFilters($request) + ['event' => $event?->getKey()],
            fn ($value) => $value !== null && $value !== '',
        );
    }

    public static function eventFrom(Request $request): ?Event
    {
        $id = self::listFilters($request)['event'] ?? null;

        return $id !== null ? Event::query()->find((int) $id) : app(CurrentEventService::class)->forPanel();
    }

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return self::filterRules();
    }

    /** An invalid filter goes back to the list without that filter and with a message, never a 500. */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            redirect()->route('panel.signups.index')->withErrors([
                'filters' => 'Een filter is ongeldig en is niet toegepast.',
            ]),
        );
    }
}
