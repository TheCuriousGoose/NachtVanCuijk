<?php

namespace App\Services\Participants;

use App\Models\CompetitionGame;
use App\Models\Event;
use App\Models\Signup;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class CompetitionService
{
    private const PER_PAGE = 50;

    /** @return Collection<int, CompetitionGame> with "players_count" */
    public function games(?Event $event): Collection
    {
        if ($event === null) {
            return new Collection;
        }

        return CompetitionGame::query()
            ->ofEdition($event)
            ->withCount(['signups as players_count' => fn (Builder $signups) => $signups->where('signups.event_id', $event->getKey())])
            ->orderBy('id')
            ->get();
    }

    /** @return LengthAwarePaginator<int, Signup> */
    public function players(Event $event, CompetitionGame $game): LengthAwarePaginator
    {
        return $this->of($event)
            ->whereHas('competitionGames', fn (Builder $games) => $games->whereKey($game->getKey()))
            ->with('classroom')
            ->byName()
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /** @return array<int, string> who can still be added, for a select */
    public function candidates(Event $event, CompetitionGame $game): array
    {
        return $this->of($event)
            ->whereDoesntHave('competitionGames', fn (Builder $games) => $games->whereKey($game->getKey()))
            ->with('classroom')
            ->byName()
            ->get()
            ->mapWithKeys(fn (Signup $signup) => [$signup->getKey() => $signup->full_name.' - '.($signup->classroom?->number ?? ($signup->is_visitor ? 'bezoeker' : $signup->student_number))])
            ->all();
    }

    public function isPlayedAt(CompetitionGame $game, Event $event): bool
    {
        return CompetitionGame::query()->ofEdition($event)->whereKey($game->getKey())->exists();
    }

    public function add(Signup $signup, CompetitionGame $game): void
    {
        $signup->competitionGames()->syncWithoutDetaching([$game->getKey()]);
    }

    public function remove(Signup $signup, CompetitionGame $game): void
    {
        $signup->competitionGames()->detach($game->getKey());
    }

    /** @return Builder<Signup> */
    private function of(Event $event): Builder
    {
        return Signup::query()->where('event_id', $event->getKey());
    }
}
