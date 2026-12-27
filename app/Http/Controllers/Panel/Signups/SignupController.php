<?php

namespace App\Http\Controllers\Panel\Signups;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Signups\SignupFilterRequest;
use App\Http\Requests\Panel\Signups\SignupRequest;
use App\Http\Requests\Panel\Signups\UpdateSignupRequest;
use App\Models\Classroom;
use App\Models\Event;
use App\Models\MailOptOut;
use App\Models\Signup;
use App\Services\Events\CurrentEventService;
use App\Services\Signups\CompetitionService;
use App\Services\Signups\SignupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SignupController extends Controller
{
    private const PER_PAGE = 25;

    public function __construct(
        private SignupService $signups,
        private CurrentEventService $currentEvent,
        private CompetitionService $competitions,
    ) {}

    public function index(SignupFilterRequest $request): View
    {
        $filters = $request->validated();
        $event = isset($filters['event']) ? Event::find((int) $filters['event']) : $this->currentEvent->forPanel();

        $signups = Signup::query()
            ->where('event_id', $event?->getKey())
            ->with('classroom')
            ->matching($filters)
            ->byName()
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('panel.signups.index', [
            'signups' => $signups,
            'event' => $event,
            'events' => $this->currentEvent->options(),
            'otherEvent' => $event && ! $event->is($this->currentEvent->forPanel()) ? $event : null,
            'classrooms' => Classroom::query()->orderBy('number')->get(),
            'back' => array_filter($filters + ['event' => $event?->getKey()], fn ($value) => $value !== null && $value !== ''),
        ]);
    }

    public function create(Request $request): View
    {
        $event = SignupFilterRequest::eventFrom($request);

        return view('panel.signups.form', [
            'signup' => new Signup,
            'event' => $event,
            'classrooms' => $this->signups->classroomChoices($event),
            'games' => $this->competitions->games($event),
            'back' => SignupFilterRequest::returnFilters($request, $event),
        ]);
    }

    public function store(SignupRequest $request): RedirectResponse
    {
        $event = $request->signupEvent();

        if ($event === null) {
            return to_route('panel.signups.index')->with('error', 'Er is geen editie om een inschrijving aan toe te voegen.');
        }

        $signup = $this->signups->add($event, $request->validated());

        return to_route('panel.signups.index', SignupFilterRequest::listFilters($request))
            ->with('success', "Inschrijving van {$signup->full_name} is toegevoegd.");
    }

    public function edit(Request $request, Signup $signup): View
    {
        return view('panel.signups.form', [
            'signup' => $signup,
            'event' => $signup->event,
            'optedOut' => MailOptOut::covers($signup->email),
            'classrooms' => $this->signups->classroomChoices($signup->event),
            'games' => $this->competitions->games($signup->event),
            'back' => SignupFilterRequest::returnFilters($request, $signup->event),
        ]);
    }

    public function save(SignupRequest $request, Signup $signup): RedirectResponse
    {
        $this->signups->change($signup, $request->validated());

        return to_route('panel.signups.index', SignupFilterRequest::listFilters($request))
            ->with('success', "Inschrijving van {$signup->full_name} is opgeslagen.");
    }

    public function destroy(Request $request, Signup $signup): RedirectResponse
    {
        $name = $signup->full_name;
        $this->signups->delete($signup);

        return to_route('panel.signups.index', SignupFilterRequest::listFilters($request))
            ->with('success', "Inschrijving van {$name} is verwijderd.");
    }

    public function update(UpdateSignupRequest $request, Signup $signup): JsonResponse
    {
        $signup->update($request->validated());

        return response()->json([
            'id' => $signup->id,
            'is_present' => $signup->is_present,
            'has_paid_snack_car' => $signup->has_paid_snack_car,
        ]);
    }
}
