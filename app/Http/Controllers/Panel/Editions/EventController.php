<?php

namespace App\Http\Controllers\Panel\Editions;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Editions\EventRequest;
use App\Models\CompetitionGame;
use App\Models\Event;
use App\Services\Content\PageBlocks;
use App\Services\Editions\CurrentEdition;
use App\Services\Settings\SiteSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** The editions of the Nacht van Cuijk. */
class EventController extends Controller
{
    private const ACTIVE_CANNOT_BE_DELETED = 'De actieve editie kan niet worden verwijderd. Activeer eerst een andere editie.';

    public function index(): View
    {
        return view('panel.editions.events.index', [
            'events' => Event::query()->withCount('signups')->latestFirst()->get(),
        ]);
    }

    /**
     * A new edition starts with the price and games of the latest one. The location is the one chosen
     * in the settings, or else that of the latest edition.
     */
    public function create(SiteSettings $settings): View
    {
        $latest = Event::query()->latestFirst()->first();

        return view('panel.editions.events.form', [
            'event' => new Event([
                'snack_car_price' => $latest->snack_car_price ?? 0,
                // Only the time of day is shown; it is put behind the new start.
                'ends_at' => $latest?->ends_at,
                'location_name' => $settings->chosen('location_name') ?? $latest?->location_label ?? $settings->locationName(),
                'location_address' => $settings->chosen('location_address') ?? $latest?->address_label ?? $settings->locationAddress(),
            ]),
            'games' => $this->games(),
            'selectedGames' => $latest?->competitionGames->modelKeys() ?? [],
            'pageSources' => Event::query()->latestFirst()->get()
                ->mapWithKeys(fn (Event $event) => [(string) $event->getKey() => $event->select_label])
                ->all() + ['default' => 'Standaardinhoud'],
            'pageSource' => $latest ? (string) $latest->getKey() : 'default',
        ]);
    }

    public function store(EventRequest $request, PageBlocks $pages): RedirectResponse
    {
        $event = DB::transaction(function () use ($request, $pages): Event {
            // Decided before the new edition exists: without a choice the latest one is copied.
            $choice = $request->validated('copy_pages_from') ?? Event::query()->latestFirst()->first()?->getKey() ?? 'default';
            $source = $choice === 'default' ? null : Event::query()->find((int) $choice);

            $event = Event::create($request->eventAttributes());
            $event->competitionGames()->sync($request->gameIds());
            $source ? $pages->copy($source, $event) : $pages->createDefaults($event);

            return $event;
        });

        return to_route('panel.events.index')->with(
            'success',
            "{$event->select_label} is aangemaakt en nog niet actief. Activeer de editie om de inschrijving te openen.",
        );
    }

    public function edit(Event $event): View
    {
        return view('panel.editions.events.form', [
            'event' => $event,
            'games' => $this->games(),
            'selectedGames' => $event->competitionGames->modelKeys(),
        ]);
    }

    public function update(EventRequest $request, Event $event): RedirectResponse
    {
        $kept = DB::transaction(function () use ($request, $event): Collection {
            $event->update($request->eventAttributes());

            // A game with entries in this edition stays with it, so those entries are not lost from view.
            $removed = array_diff($event->competitionGames()->allRelatedIds()->all(), $request->gameIds());
            $kept = CompetitionGame::query()
                ->whereKey($removed)
                ->whereHas('signups', fn (Builder $signups) => $signups->where('signups.event_id', $event->getKey()))
                ->orderBy('id')
                ->get();

            $event->competitionGames()->sync([...$request->gameIds(), ...$kept->modelKeys()]);

            return $kept;
        });

        $redirect = to_route('panel.events.index')->with('success', "{$event->select_label} is opgeslagen.");

        if ($kept->isNotEmpty()) {
            $redirect->with('warning', 'Niet verwijderd, omdat er al inschrijvingen voor zijn: '.$kept->implode('title', ', ').'.');
        }

        return $redirect;
    }

    public function destroy(Event $event, PageBlocks $pages, CurrentEdition $editions): RedirectResponse
    {
        if ($event->is_active) {
            return $this->refuse(self::ACTIVE_CANNOT_BE_DELETED);
        }

        if (($reason = $this->reasonToKeep($event)) !== null) {
            return $this->refuse($reason);
        }

        // The blocks go with the edition; their photos only when no other edition shows them.
        $images = $pages->imagesOfEvent($event);

        try {
            // The condition keeps an edition that was activated in the meantime.
            $deleted = Event::query()->whereKey($event->getKey())->where('is_active', false)->delete();
        } catch (QueryException $exception) {
            // A foreign key refuses the delete when a record arrived after the check above.
            return $this->refuse($this->reasonToKeep($event) ?? throw $exception);
        }

        if ($deleted === 0) {
            return $this->refuse(self::ACTIVE_CANNOT_BE_DELETED);
        }

        $editions->forget();
        $pages->release($images);

        return to_route('panel.events.index')->with('success', "{$event->select_label} is verwijderd.");
    }

    /** Opens the signup for this edition. The confirmation step is part of the page that posts here. */
    public function activate(Event $event): RedirectResponse
    {
        $event->activate();

        $redirect = to_route('panel.events.index')->with('success', "{$event->select_label} is nu de actieve editie.");

        if ($event->hasPassed()) {
            $redirect->with('warning', "Let op: {$event->select_label} ligt in het verleden. Nieuwe aanmeldingen komen nu bij deze editie.");
        }

        return $redirect;
    }

    public function open(Event $event): RedirectResponse
    {
        $event->update(['signups_open' => true]);

        return to_route('panel.events.index')->with('success', "De inschrijving voor {$event->select_label} is geopend.");
    }

    public function close(Event $event): RedirectResponse
    {
        $event->update(['signups_open' => false]);

        return to_route('panel.events.index')->with('success', "De inschrijving voor {$event->select_label} is gesloten.");
    }

    /** Why the records of this edition do not allow deleting it, or null when nothing belongs to it. */
    private function reasonToKeep(Event $event): ?string
    {
        return $event->signups()->exists()
            ? 'Deze editie heeft aanmeldingen en kan daarom niet worden verwijderd.'
            : null;
    }

    /** @return Collection<int, CompetitionGame> */
    private function games(): Collection
    {
        return CompetitionGame::query()->orderBy('id')->get();
    }

    private function refuse(string $message): RedirectResponse
    {
        return to_route('panel.events.index')->with('error', $message);
    }
}
