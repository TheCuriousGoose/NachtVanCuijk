<?php

namespace App\Http\Controllers\Panel\Events;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\Events\CurrentEventService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class EventSelectionController extends Controller
{
    public function __invoke(Request $request, CurrentEventService $currentEvent): RedirectResponse
    {
        $data = $request->validate([
            'event' => ['required', 'integer', 'exists:events,id'],
            'from' => ['nullable', 'string', 'max:100'],
        ]);

        $event = Event::query()->findOrFail($data['event']);
        $currentEvent->choose($event);

        // A screen with an event in its url or filters would keep showing the old one.
        return match (true) {
            Str::is('panel.pages.*', $data['from'] ?? '') => to_route('panel.pages.index', $event),
            Str::is('panel.signups.*', $data['from'] ?? '') => to_route('panel.signups.index'),
            Str::is('panel.competitions.*', $data['from'] ?? '') => to_route('panel.competitions.index'),
            default => back(),
        };
    }
}
