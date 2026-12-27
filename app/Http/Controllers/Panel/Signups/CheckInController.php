<?php

namespace App\Http\Controllers\Panel\Signups;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Signups\UpdateCheckInRequest;
use App\Models\Signup;
use App\Services\Events\CurrentEventService;
use App\Services\Signups\CheckInService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CheckInController extends Controller
{
    public function __construct(private CheckInService $checkIn, private CurrentEventService $currentEvent) {}

    public function index(Request $request): View
    {
        $event = $this->currentEvent->forPanel();
        $query = $request->query('q');
        $search = is_string($query) ? Str::limit(trim($query), 100, '') : '';
        $signups = $this->checkIn->signups($event);

        return view('panel.signups.check-in', [
            'event' => $event,
            'signups' => $signups,
            'search' => $search,
            // Everyone is rendered and the rest hidden, so typing can widen the search again.
            'found' => $search === '' ? null : array_flip($this->checkIn->matchingIds($event, $search)),
            'counts' => $this->checkIn->counts($event),
            'latest' => (int) $signups->max('id'),
        ]);
    }

    public function state(): JsonResponse
    {
        return response()
            ->json($this->checkIn->state($this->currentEvent->forPanel()))
            ->header('Cache-Control', 'no-store, private');
    }

    public function update(UpdateCheckInRequest $request, Signup $signup): JsonResponse|RedirectResponse
    {
        [$field, $value] = $request->mark();
        $changed = $this->checkIn->mark($signup, $field, $value);
        $message = $this->message($signup->full_name, $field, $value, $changed);

        if ($request->expectsJson()) {
            return response()->json([
                'id' => $signup->id,
                'is_present' => $signup->is_present,
                'has_paid_snack_car' => $signup->has_paid_snack_car,
                'changed' => $changed,
                'message' => $message,
                'counts' => $this->checkIn->counts($signup->event),
            ]);
        }

        return redirect()
            ->route('panel.check-in.index', array_filter(['q' => $request->validated('q')]))
            ->withFragment("signup-{$signup->id}")
            ->with('check_in', ['id' => $signup->id, 'field' => $field, 'message' => $message]);
    }

    private function message(string $name, string $field, bool $value, bool $changed): string
    {
        return match (true) {
            $field === 'is_present' && $value => $changed ? "{$name} is binnen." : "{$name} was al binnen.",
            $field === 'is_present' => "{$name} staat weer op niet binnen.",
            $value => $changed ? "{$name} heeft de frietkar betaald." : "{$name} had al betaald. Niet nog eens innen.",
            default => "De betaling van {$name} is teruggezet.",
        };
    }
}
