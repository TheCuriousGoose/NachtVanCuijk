<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Support\Events\EventIcsRenderer;
use Illuminate\Http\Response;

class EventCalendarController extends Controller
{
    public function __invoke(Event $event): Response
    {
        // Another edition may not be public yet.
        abort_unless($event->is_active, 404);

        return response(EventIcsRenderer::render($event), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="nacht-van-cuijk.ics"',
        ]);
    }
}
