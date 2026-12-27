<?php

namespace App\Http\Controllers\Panel\Participants;

use App\Http\Controllers\Controller;
use App\Models\Signup;
use App\Services\Mail\MailSettings;
use Illuminate\Http\RedirectResponse;

/** "Opnieuw versturen" of the confirmation mail of one signup. */
class SignupConfirmationController extends Controller
{
    public function __invoke(Signup $signup): RedirectResponse
    {
        if (! $signup->sendConfirmation()) {
            return back()->with('error', "De bevestiging aan {$signup->full_name} is niet verstuurd. Controleer het adres en de mailinstellingen.");
        }

        return back()->with('success', MailSettings::delivers()
            ? "De bevestiging is verstuurd aan {$signup->full_name}."
            : 'De bevestiging is verwerkt, maar niet echt verstuurd: de mailer levert niets af.');
    }
}
