<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreHotLapRequest;
use App\Models\Event;
use App\Models\HotLap;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class HotLapController extends Controller
{
    /** The ranking belongs to the current edition. */
    public function index(): View
    {
        $event = Event::current();

        return view('pages.hot-laps', [
            'event' => $event,
            'hotLaps' => $event
                ? $event->hotLaps()->orderBy('lap_time_ms')->orderBy('id')->get()
                : collect(),
        ]);
    }

    public function store(StoreHotLapRequest $request): RedirectResponse
    {
        $request->currentEvent()->hotLaps()->create([
            'name' => $request->validated('name'),
            'lap_time_ms' => HotLap::parse($request->validated('time')),
        ]);

        return to_route('hot-laps.index')->with('success', 'Rondetijd opgeslagen.');
    }
}
