<?php

namespace App\Services\Participants;

use App\Models\Event;
use App\Models\Signup;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;

class SignupListQuery
{
    /** @return Collection<int, Signup> */
    public function all(?Event $event): Collection
    {
        return Signup::query()
            ->where('event_id', $event?->getKey())
            ->with(['classroom', 'competitionGames'])
            ->byName()
            ->get();
    }

    /**
     * @param  Collection<int, Signup>  $signups
     * @return BaseCollection<string, Collection<int, Signup>> classrooms first, then visitors and the rest
     */
    public function byRoom(Collection $signups): BaseCollection
    {
        return $signups
            ->groupBy(fn (Signup $signup) => $signup->classroom
                ? 'Lokaal '.$signup->classroom->number
                : ($signup->is_visitor ? 'Bezoekers' : 'Zonder lokaal'))
            ->sortKeysUsing(fn (string $a, string $b) => [! str_starts_with($a, 'Lokaal '), $a] <=> [! str_starts_with($b, 'Lokaal '), $b]);
    }
}
