<?php

namespace App\Http\Controllers;

use App\Enums\BlockPage;
use App\Http\Requests\StoreSignupRequest;
use App\Models\Classroom;
use App\Models\Event;
use App\Models\Signup;
use App\Services\CurrentEdition;
use App\Services\EventPage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SignupController extends Controller
{
    /** Session key that unlocks the confirmation page. */
    private const CONFIRMATION = 'signup_confirmation';

    /** What the ticket on the confirmation page shows: the name and the classroom, nothing else. */
    private const TICKET = 'signup_ticket';

    private const CLOSED = 'Je inschrijving is niet opgeslagen: de inschrijving is gesloten.';

    public function create(EventPage $page, CurrentEdition $editions): View
    {
        return $page->view(BlockPage::Signup, $editions->active());
    }

    public function store(StoreSignupRequest $request): RedirectResponse
    {
        $event = $request->currentEvent();
        $signup = $this->register($request, $event);

        // Outside the transaction: a mail server problem must not undo the signup.
        $signup->sendConfirmation();

        $request->session()->put(self::CONFIRMATION, $event->getKey());
        $request->session()->put(self::TICKET, [
            'name' => $signup->full_name,
            // Null for a visitor, who has no place.
            'classroom' => $signup->classroom()->value('number'),
        ]);

        return to_route('signup.confirmation');
    }

    public function confirmation(EventPage $page): View|RedirectResponse
    {
        if (! session()->has(self::CONFIRMATION)) {
            return to_route('signup.create');
        }

        // The edition of the signup, which need not be the current one any more.
        $event = Event::query()->find(session(self::CONFIRMATION));

        return $page->view(BlockPage::Confirmation, $event, extra: ['ticket' => session(self::TICKET)]);
    }

    /**
     * Saves the signup. The locks make concurrent requests wait for each other, so the
     * checks below still hold when the row is inserted.
     */
    private function register(StoreSignupRequest $request, Event $event): Signup
    {
        $data = $request->validated();
        $isVisitor = (bool) $data['visitor'];

        return DB::transaction(function () use ($request, $event, $data, $isVisitor): Signup {
            // Visitors have no classroom to lock, so duplicates are serialised on the event.
            // Closing the signups updates the same row, so the check also holds until the insert.
            $locked = Event::query()->whereKey($event->getKey())->lockForUpdate()->first();

            if (! $locked?->signups_open) {
                throw new HttpResponseException(to_route('signup.create')->with('error', self::CLOSED));
            }

            $classroomId = $isVisitor ? null : $this->claimPlace((int) $data['classroom_id'], $event);

            if ($request->isSignedUp($data['email'])) {
                throw ValidationException::withMessages(['email' => StoreSignupRequest::ALREADY_SIGNED_UP]);
            }

            return $event->signups()->create([
                'classroom_id' => $classroomId,
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'student_number' => $data['student_number'],
                'email' => $data['email'],
                'is_visitor' => $isVisitor,
                'wants_snack_car' => (bool) $data['snack_car'],
                'wants_updates' => $request->boolean('wants_updates'),
            ]);
        }, attempts: 3);
    }

    /** @throws ValidationException when the classroom is full or gone */
    private function claimPlace(int $classroomId, Event $event): int
    {
        Classroom::query()->whereKey($classroomId)->lockForUpdate()->first();

        // Counted after the lock: a count inside the locking query could be stale.
        $classroom = Classroom::query()->withOccupancy($event)->find($classroomId);

        if ($classroom === null || $classroom->isFull()) {
            throw ValidationException::withMessages(['classroom_id' => 'Dit lokaal is vol. Kies een ander lokaal.']);
        }

        return $classroomId;
    }
}
