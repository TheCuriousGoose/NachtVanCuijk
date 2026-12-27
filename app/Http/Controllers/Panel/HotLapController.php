<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\HotLapFilterRequest;
use App\Http\Requests\Panel\HotLapRequest;
use App\Models\Event;
use App\Models\HotLap;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** Lap times per edition, fastest first. */
class HotLapController extends Controller
{
    public function index(HotLapFilterRequest $request): View
    {
        $edition = $this->edition($request);

        return view('panel.hot-laps.index', [
            'edition' => $edition,
            'editions' => $this->editions(),
            'hotLaps' => $edition
                ? HotLap::query()->where('event_id', $edition->getKey())->orderBy('lap_time_ms')->orderBy('id')->get()
                : collect(),
        ]);
    }

    public function create(HotLapFilterRequest $request): View
    {
        return view('panel.hot-laps.form', [
            'hotLap' => new HotLap,
            'edition' => $this->edition($request),
        ]);
    }

    public function store(HotLapRequest $request): RedirectResponse
    {
        $edition = Event::query()->findOrFail($request->integer('event'));

        $hotLap = $edition->hotLaps()->create([
            'name' => $request->string('name')->toString(),
            'lap_time_ms' => HotLap::parse($request->string('time')->toString()),
        ]);

        return to_route('panel.hot-laps.index', ['event' => $edition->getKey()])
            ->with('success', "Rondetijd van {$hotLap->name} is toegevoegd.");
    }

    public function edit(HotLap $hotLap): View
    {
        return view('panel.hot-laps.form', ['hotLap' => $hotLap, 'edition' => $hotLap->event]);
    }

    public function update(HotLapRequest $request, HotLap $hotLap): RedirectResponse
    {
        $hotLap->update([
            'name' => $request->string('name')->toString(),
            'lap_time_ms' => HotLap::parse($request->string('time')->toString()),
        ]);

        return to_route('panel.hot-laps.index', ['event' => $hotLap->event_id])
            ->with('success', "Rondetijd van {$hotLap->name} is opgeslagen.");
    }

    public function destroy(HotLap $hotLap): RedirectResponse
    {
        $eventId = $hotLap->event_id;
        $name = $hotLap->name;
        $hotLap->delete();

        return to_route('panel.hot-laps.index', ['event' => $eventId])
            ->with('success', "Rondetijd van {$name} is verwijderd.");
    }

    /** The chosen edition, else the active one, else the latest one. */
    private function edition(HotLapFilterRequest $request): ?Event
    {
        $id = $request->validated('event');

        return $id !== null ? Event::query()->find((int) $id) : Event::currentOrLatest();
    }

    /** @return Collection<int, string> */
    private function editions(): Collection
    {
        return Event::query()->latestFirst()->get()
            ->mapWithKeys(fn (Event $event) => [$event->getKey() => $event->select_label]);
    }
}
