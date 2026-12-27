<?php

namespace App\Http\Controllers\Public;

use App\Enums\BlockPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Public\StoreSignupRequest;
use App\Models\Event;
use App\Services\Content\EventPage;
use App\Services\Participants\Signups;
use App\Support\Signups\SignupConfirmationSession;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SignupController extends Controller
{
    private const CLOSED = 'Je inschrijving is niet opgeslagen: de inschrijving is gesloten.';

    public function store(StoreSignupRequest $request, Signups $signups): RedirectResponse
    {
        if ($request->isRepeat()) {
            return to_route('signup.confirmation');
        }

        $signup = $signups->register($request->currentEvent(), $request->validated(), $request->boolean('wants_updates'));

        if ($signup === null) {
            return to_route('signup.create')->with('error', self::CLOSED);
        }

        // Outside the transaction: a mail server problem must not undo the signup.
        $mailed = $signup->sendConfirmation();

        SignupConfirmationSession::keep($request->session(), $signup, $mailed, $request->fingerprint());

        return to_route('signup.confirmation');
    }

    public function confirmation(Request $request, EventPage $page): View|RedirectResponse
    {
        $confirmation = SignupConfirmationSession::read($request->session());

        if ($confirmation === null) {
            return to_route('signup.create');
        }

        // Not the current event: that may have changed since the signup.
        $event = Event::query()->find($confirmation['event'] ?? null);

        return $page->view(BlockPage::Confirmation, $event, extra: ['ticket' => $confirmation]);
    }
}
