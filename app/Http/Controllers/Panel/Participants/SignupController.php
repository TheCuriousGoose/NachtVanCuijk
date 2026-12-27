<?php

namespace App\Http\Controllers\Panel\Participants;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Participants\SignupFilterRequest;
use App\Http\Requests\Panel\Participants\SignupRequest;
use App\Http\Requests\Panel\Participants\UpdateSignupRequest;
use App\Models\Classroom;
use App\Models\Event;
use App\Models\MailOptOut;
use App\Models\Signup;
use App\Services\Editions\CurrentEdition;
use App\Services\Participants\CompetitionService;
use App\Services\Participants\Signups;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SignupController extends Controller
{
    private const PER_PAGE = 25;

    public function __construct(
        private Signups $signups,
        private CurrentEdition $editions,
        private CompetitionService $competitions,
    ) {}

    public function index(SignupFilterRequest $request): View
    {
        $filters = $request->validated();
        $edition = isset($filters['event']) ? Event::find((int) $filters['event']) : $this->editions->forPanel();

        $signups = Signup::query()
            ->where('event_id', $edition?->getKey())
            ->with('classroom')
            ->matching($filters)
            ->byName()
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('panel.participants.signups.index', [
            'signups' => $signups,
            'edition' => $edition,
            'editions' => $this->editions->options(),
            'otherEvent' => $edition && ! $edition->is($this->editions->forPanel()) ? $edition : null,
            'classrooms' => Classroom::query()->orderBy('number')->get(),
            'back' => array_filter($filters + ['event' => $edition?->getKey()], fn ($value) => $value !== null && $value !== ''),
        ]);
    }

    public function create(Request $request): View
    {
        $edition = SignupFilterRequest::editionOf($request);

        return view('panel.participants.signups.form', [
            'signup' => new Signup,
            'edition' => $edition,
            'classrooms' => $this->signups->classroomChoices($edition),
            'games' => $this->competitions->games($edition),
            'back' => SignupFilterRequest::returnFilters($request, $edition),
        ]);
    }

    public function store(SignupRequest $request): RedirectResponse
    {
        $edition = $request->edition();

        if ($edition === null) {
            return to_route('panel.signups.index')->with('error', 'Er is geen editie om een inschrijving aan toe te voegen.');
        }

        $signup = $this->signups->add($edition, $request->validated());

        return to_route('panel.signups.index', SignupFilterRequest::listFilters($request))
            ->with('success', "Inschrijving van {$signup->full_name} is toegevoegd.");
    }

    public function edit(Request $request, Signup $signup): View
    {
        return view('panel.participants.signups.form', [
            'signup' => $signup,
            'edition' => $signup->event,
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
