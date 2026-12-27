<?php

namespace App\Services\Participants;

use App\Models\Event;
use App\Models\Signup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class CheckInService
{
    /** @return Collection<int, Signup> */
    public function signups(?Event $event): Collection
    {
        return $this->of($event)->with('classroom')->byName()->get();
    }

    /** @return array<int, int> signup ids */
    public function matchingIds(?Event $event, string $search): array
    {
        return $this->of($event)->matching(['search' => $search])->pluck('id')->all();
    }

    /** @return array{total: int, present: int, snack: int, paid: int} */
    public function counts(?Event $event): array
    {
        return [
            'total' => $this->of($event)->count(),
            'present' => $this->of($event)->where('is_present', true)->count(),
            'snack' => $this->of($event)->where('wants_snack_car', true)->count(),
            'paid' => $this->of($event)->where('has_paid_snack_car', true)->count(),
        ];
    }

    /** @return array{counts: array{total: int, present: int, snack: int, paid: int}, present: array<int, int>, paid: array<int, int>, latest: int} */
    public function state(?Event $event): array
    {
        return [
            'counts' => $this->counts($event),
            'present' => $this->of($event)->where('is_present', true)->pluck('id')->all(),
            'paid' => $this->of($event)->where('has_paid_snack_car', true)->pluck('id')->all(),
            'latest' => (int) $this->of($event)->max('id'),
        ];
    }

    /**
     * @param  'is_present'|'has_paid_snack_car'  $field
     * @return bool whether this call changed the value
     */
    public function mark(Signup $signup, string $field, bool $value): bool
    {
        // One conditional UPDATE: of two phones pressing at once only one changes the value.
        $changed = Signup::query()
            ->whereKey($signup->getKey())
            ->where($field, ! $value)
            ->update([$field => $value]) > 0;

        $signup->refresh();

        return $changed;
    }

    /** @return Builder<Signup> */
    private function of(?Event $event): Builder
    {
        return Signup::query()->where('event_id', $event?->getKey());
    }
}
