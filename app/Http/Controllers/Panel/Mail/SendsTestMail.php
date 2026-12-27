<?php

namespace App\Http\Controllers\Panel\Mail;

use App\Services\Mail\MailSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Sends one mail right away and says how it went, without passing on the mail server's words. */
trait SendsTestMail
{
    private function sendTestMail(string $email, Mailable $mail): RedirectResponse
    {
        try {
            Mail::to($email)->send($mail);
        } catch (Throwable $exception) {
            // The message can quote the server, the login or the address, so only the type is shown.
            Log::warning('Test mail failed.', ['exception' => $exception::class, 'code' => $exception->getCode()]);

            return back()->withInput()->with('error', 'De testmail is niet verstuurd ('.class_basename($exception).'). Controleer de mailinstellingen.');
        }

        return back()->with('success', MailSettings::delivers()
            ? "De testmail is verstuurd naar {$email}."
            : 'De testmail is verwerkt, maar niet echt verstuurd: de mailer levert niets af.');
    }
}
