<?php

namespace App\Http\Controllers\Panel\System;

use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\CompetitionGame;
use App\Models\ContactMessage;
use App\Models\Event;
use App\Models\Mailing;
use App\Services\Editions\CurrentEdition;
use App\Services\Mail\MailSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** The dashboard of the edition the organiser works in. */
class DashboardController extends Controller
{
    private const DAYS_IN_CHART = 30;

    private const LATEST_SIGNUPS = 5;

    public function __invoke(Request $request, CurrentEdition $editions): View
    {
        $edition = $editions->forPanel();
        $data = ['username' => $request->user()->username, 'edition' => $edition];

        if ($edition === null) {
            return view('panel.system.dashboard', $data + ['attention' => [
                ['text' => 'Er is nog geen editie.', 'url' => route('panel.events.create'), 'link' => 'Editie aanmaken'],
                ...$this->messageAttention(),
                ...$this->mailAttention(),
            ]]);
        }

        $totals = $this->totals($edition);
        $classrooms = Classroom::query()->withOccupancy($edition)->orderBy('number')->get();

        return view('panel.system.dashboard', $data + [
            'totals' => $totals,
            'comparison' => $this->comparison($edition, $totals['total']),
            'classrooms' => $classrooms,
            'days' => $this->signupsPerDay($edition),
            'games' => $this->entriesPerGame($edition),
            'latest' => $edition->signups()->with('classroom')->latest()->latest('id')->limit(self::LATEST_SIGNUPS)->get(),
            'attention' => [...$this->attention($edition, $editions->active(), $classrooms, $totals['mail_failed']), ...$this->messageAttention(), ...$this->mailAttention()],
        ]);
    }

    /** @return array<string, int> Counted by the database in one query. */
    private function totals(Event $edition): array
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
    private function comparison(Event $edition, int $total): array|string|null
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
    private function signupsPerDay(Event $edition): array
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

    /** The games of the edition and those with entries in it, most entries first. */
    private function entriesPerGame(Event $edition): Collection
    {
        return CompetitionGame::query()
            ->withCount([
                'signups as entries_count' => fn ($signups) => $signups->where('signups.event_id', $edition->getKey()),
                'events as offered_count' => fn ($events) => $events->where('events.id', $edition->getKey()),
            ])
            ->orderBy('id')
            ->get()
            ->filter(fn (CompetitionGame $game) => (int) $game->entries_count > 0 || (int) $game->offered_count > 0)
            ->sortByDesc(fn (CompetitionGame $game) => (int) $game->entries_count)
            ->values();
    }

    /**
     * What an organiser should look at, each with a link to where it can be solved.
     *
     * @param  Collection<int, Classroom>  $classrooms
     * @return list<array{text: string, url: string, link: string}>
     */
    private function attention(Event $edition, ?Event $active, Collection $classrooms, int $failedMails): array
    {
        $items = [];
        $add = function (string $text, string $route, string $link, array $parameters = []) use (&$items): void {
            $items[] = ['text' => $text, 'url' => route($route, $parameters), 'link' => $link];
        };

        // The checks on dates and signups are about the edition on the website, not one that is being prepared.
        if ($active === null) {
            $add('Er is geen actieve editie: de website toont geen datum en niemand kan zich inschrijven.', 'panel.events.index', 'Naar edities');
        } elseif (! $edition->is($active)) {
            // The switcher says that this one is not on the website.
        } elseif ($edition->hasPassed()) {
            $add(
                $edition->signups_open ? 'De actieve editie is voorbij en de inschrijving staat nog open.' : 'De actieve editie is voorbij.',
                'panel.events.index',
                'Naar edities',
            );
        } elseif (! $edition->signups_open) {
            $add('De inschrijving is gesloten.', 'panel.events.index', 'Naar edities');
        }

        if ((int) $classrooms->sum('capacity') === 0) {
            $add('Er zijn geen lokalen met plekken: deelnemers kunnen zich niet inschrijven.', 'panel.classrooms.index', 'Naar klaslokalen');
        }

        if ($failedMails > 0) {
            $add(
                $failedMails === 1 ? 'Bij 1 aanmelding is de bevestigingsmail mislukt.' : "Bij {$failedMails} aanmeldingen is de bevestigingsmail mislukt.",
                'panel.signups.index',
                'Bekijk ze',
                ['event' => $edition->getKey(), 'confirmation' => 'failed'],
            );
        }

        // A room with capacity 0 is out of use, not full, unless someone is still in it.
        $full = $classrooms->filter(fn (Classroom $classroom) => $classroom->isFull() && ($classroom->capacity > 0 || $classroom->signups_count > 0));

        if ($full->isNotEmpty()) {
            $add(($full->count() === 1 ? 'Vol lokaal: ' : 'Volle lokalen: ').$full->implode('number', ', ').'.', 'panel.classrooms.index', 'Naar klaslokalen');
        }

        return $items;
    }

    /** @return list<array{text: string, url: string, link: string}> Messages nobody has read yet. */
    private function messageAttention(): array
    {
        $unread = ContactMessage::query()->unread()->count();

        return $unread === 0 ? [] : [[
            'text' => $unread === 1 ? 'Er is 1 ongelezen bericht.' : "Er zijn {$unread} ongelezen berichten.",
            'url' => route('panel.messages.index'),
            'link' => 'Naar berichten',
        ]];
    }

    /** @return list<array{text: string, url: string, link: string}> Mail problems, whatever the edition. */
    private function mailAttention(): array
    {
        $items = [];
        $settings = route('panel.settings.index');

        if (! MailSettings::delivers()) {
            $items[] = ['text' => 'E-mail wordt niet echt verstuurd (mailer "'.config('mail.default').'").', 'url' => $settings, 'link' => 'Naar e-mail'];
        }

        if (! Mailing::schedulerRanRecently()) {
            $items[] = ['text' => 'De planner loopt niet: mailings blijven in de wachtrij staan.', 'url' => $settings, 'link' => 'Naar e-mail'];
        }

        return $items;
    }
}
