<?php

namespace App\Http\Controllers\Panel\Signups;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\Events\CurrentEventService;
use App\Services\Signups\SignupCsvExporter;
use App\Services\Signups\SignupListQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SignupExportController extends Controller
{
    public function __construct(private SignupListQuery $signups, private CurrentEventService $currentEvent) {}

    public function print(Request $request): Response
    {
        $event = $this->event($request);
        $signups = $this->signups->all($event);
        $byRoom = $request->query('sort') === 'room';

        return $this->uncached(response()->view('panel.signups.print', [
            'event' => $event,
            'byRoom' => $byRoom,
            'total' => $signups->count(),
            'groups' => $byRoom ? $this->signups->byRoom($signups) : collect(['' => $signups]),
        ]));
    }

    public function csv(Request $request, SignupCsvExporter $exporter): Response
    {
        $event = $this->event($request);
        $date = $event?->starts_at->format('Y-m-d') ?? 'geen-editie';

        return $this->uncached(response($exporter->export($this->signups->all($event)), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="inschrijvingen-'.$date.'.csv"',
            'X-Content-Type-Options' => 'nosniff',
        ]));
    }

    private function event(Request $request): ?Event
    {
        $id = $request->query('event');

        if ($id === null) {
            return $this->currentEvent->forPanel();
        }

        abort_unless(is_string($id) && ctype_digit($id), 404);

        return Event::query()->findOrFail((int) $id);
    }

    private function uncached(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
