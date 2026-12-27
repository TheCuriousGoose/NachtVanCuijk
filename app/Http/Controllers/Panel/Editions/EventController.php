<?php

namespace App\Http\Controllers\Panel\Editions;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Editions\EventRequest;
use App\Models\CompetitionGame;
use App\Models\Event;
use App\Services\Editions\CurrentEdition;
use App\Services\Editions\Editions;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** The editions of the Nacht van Cuijk. */
class EventController extends Controller
{
    public function index(): View
    {
        return view('panel.editions.events.index', [
            'events' => Event::query()->withCount('signups')->latestFirst()->get(),
        ]);
    }

    /** A new edition starts with the price, location and games of the latest one. */
    public function create(Editions $editions, CurrentEdition $current): View
    {
        $latest = $editions->latest();

        return view('panel.editions.events.form', [
            'event' => $editions->draft(),
            'games' => $this->games(),
            'selectedGames' => $latest?->competitionGames->modelKeys() ?? [],
            'pageSources' => $current->options()->all() + ['default' => 'Standaardinhoud'],
            'pageSource' => $latest ? (string) $latest->getKey() : 'default',
        ]);
    }

    public function store(EventRequest $request, Editions $editions): RedirectResponse
    {
        $event = $editions->create($request->eventAttributes(), $request->gameIds(), $request->validated('copy_pages_from'));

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

    public function update(EventRequest $request, Editions $editions, Event $event): RedirectResponse
    {
        $kept = $editions->update($event, $request->eventAttributes(), $request->gameIds());
        $redirect = to_route('panel.events.index')->with('success', "{$event->select_label} is opgeslagen.");

        if ($kept->isNotEmpty()) {
            $redirect->with('warning', 'Niet verwijderd, omdat er al inschrijvingen voor zijn: '.$kept->implode('title', ', ').'.');
        }

        return $redirect;
    }

    public function destroy(Editions $editions, Event $event): RedirectResponse
    {
        $name = $event->select_label;

        if (($refusal = $editions->delete($event)) !== null) {
            return to_route('panel.events.index')->with('error', $refusal);
        }

        return to_route('panel.events.index')->with('success', "{$name} is verwijderd.");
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

    /** @return Collection<int, CompetitionGame> */
    private function games(): Collection
    {
        return CompetitionGame::query()->orderBy('id')->get();
    }
}
