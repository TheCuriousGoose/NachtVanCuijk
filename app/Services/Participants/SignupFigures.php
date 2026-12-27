<?php

namespace App\Services\Participants;

use App\Models\CompetitionGame;
use App\Models\Event;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/** The numbers about the signups of one edition. */
class SignupFigures
{
    private const DAYS_IN_CHART = 30;

    /** @return array<string, int> Counted by the database in one query. */
    public function totals(Event $edition): array
    {
        $row = $edition->signups()->toBase()->selectRaw(
            'count(*) as total,
            sum(case when is_visitor = 1 then 1 else 0 end) as visitors,
            sum(case when is_present = 1 then 1 else 0 end) as present,
            sum(case when wants_snack_car = 1 then 1 else 0 end) as snack_ordered,
            sum(case when wants_snack_car = 1 and has_paid_snack_car = 1 then 1 else 0 end) as snack_paid,
            sum(case when confirmation_failed_at is not null then 1 else 0 end) as mail_failed'
        )->first();

        // A sum over no rows is null, and some drivers return numbers as strings.
        return array_map(intval(...), (array) $row);
    }

    /**
     * How the previous edition stood the same number of days before its start.
     *
     * @return array{difference: int, days: int}|string|null null without a previous edition, a sentence when it cannot be compared
     */
    public function comparison(Event $edition, int $total): array|string|null
    {
        $previous = Event::query()->where('starts_at', '<', $edition->starts_at)->latestFirst()->first();

        if ($previous === null) {
            return null;
        }

        // Rounded: a day on which the clock changes is not exactly 24 hours.
        $days = max(0, (int) round(today()->diffInDays($edition->starts_at->copy()->startOfDay(), false)));
        $startDay = $previous->starts_at->copy()->endOfDay();

        $row = $previous->signups()->toBase()->selectRaw(
            'count(*) as total,
            sum(case when created_at <= ? then 1 else 0 end) as by_then,
            sum(case when created_at <= ? then 1 else 0 end) as before_start',
            [$startDay->copy()->subDays($days), $startDay],
        )->first();

        // On or after the start day the final numbers are compared, which needs no history.
        if ($days === 0) {
            return ['difference' => $total - (int) $row->total, 'days' => 0];
        }

        // Imported signups carry the moment of the import, so their history says nothing.
        if ((int) $row->total > 0 && (int) $row->before_start === 0) {
            return 'Van de vorige editie is niet bekend wanneer er is ingeschreven.';
        }

        return ['difference' => $total - (int) $row->by_then, 'days' => $days];
    }

    /**
     * The last days with signups, or up to today for an edition that is still coming.
     *
     * @return array{points: list<array{label: string, value: int}>, earlier: int}
     */
    public function perDay(Event $edition): array
    {
        // sqlsrv has no date() function, and a cast to date gives sqlite only the year.
        $day = $edition->getConnection()->getDriverName() === 'sqlsrv' ? 'cast(created_at as date)' : 'date(created_at)';

        $counts = $edition->signups()->toBase()
            ->whereNotNull('created_at')
            ->selectRaw("{$day} as day, count(*) as total")
            ->groupByRaw($day)
            ->orderByRaw($day)
            ->get()
            ->mapWithKeys(fn (object $row) => [substr((string) $row->day, 0, 10) => (int) $row->total]);

        if ($counts->isEmpty()) {
            return ['points' => [], 'earlier' => 0];
        }

        $last = Carbon::parse($counts->keys()->last());
        $end = $edition->hasPassed() ? $last : today()->max($last);
        $start = Carbon::parse($counts->keys()->first())->max($end->copy()->subDays(self::DAYS_IN_CHART - 1));
        $points = [];

        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            // Dutch short months end in a period ("3 feb."), which reads badly inside a sentence.
            $points[] = ['label' => rtrim($date->translatedFormat('j M'), '.'), 'value' => $counts[$date->format('Y-m-d')] ?? 0];
        }

        return [
            'points' => $points,
            'earlier' => $counts->filter(fn (int $total, string $date) => $date < $start->format('Y-m-d'))->sum(),
        ];
    }

    /** @return Collection<int, CompetitionGame> The games of the edition with their entries_count, most entries first. */
    public function entriesPerGame(Event $edition): Collection
    {
        return CompetitionGame::query()
            ->ofEdition($edition)
            ->withCount(['signups as entries_count' => fn ($signups) => $signups->where('signups.event_id', $edition->getKey())])
            ->orderBy('id')
            ->get()
            ->sortByDesc(fn (CompetitionGame $game) => (int) $game->entries_count)
            ->values();
    }
}
