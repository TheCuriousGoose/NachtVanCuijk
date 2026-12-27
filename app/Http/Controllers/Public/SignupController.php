<?php

namespace App\Http\Controllers\Public;

use App\Enums\BlockPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Public\StoreSignupRequest;
use App\Models\Event;
use App\Services\Content\EventPage;
use App\Services\Participants\Signups;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class SignupController extends Controller
{
    /** Session key that unlocks the confirmation page. */
    private const CONFIRMATION = 'signup_confirmation';

    /** What the ticket on the confirmation page shows: the name and the classroom, nothing else. */
    private const TICKET = 'signup_ticket';

    private const CLOSED = 'Je inschrijving is niet opgeslagen: de inschrijving is gesloten.';

    public function store(StoreSignupRequest $request, Signups $signups): RedirectResponse
    {
        $event = $request->currentEvent();
        $signup = $signups->register($event, $request->validated(), $request->boolean('wants_updates'));

        if ($signup === null) {
            return to_route('signup.create')->with('error', self::CLOSED);
        }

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
}
