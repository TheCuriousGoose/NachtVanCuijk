<?php

namespace App\Http\Controllers\Panel\Mail;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Mail\SendMailingRequest;
use App\Models\Mailing;
use App\Services\Editions\CurrentEdition;
use App\Services\Mail\Audience;
use App\Services\Mail\MailingSender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Starting, pausing and retrying. Sending cannot be undone, so it takes a confirmation step. */
class MailingDeliveryController extends Controller
{
    public function __construct(private readonly Audience $audience, private readonly MailingSender $sender) {}

    public function confirm(Mailing $mailing, CurrentEdition $editions): View|RedirectResponse
    {
        if (! $mailing->isDraft()) {
            return $this->alreadySent($mailing);
        }

        return view('panel.mail.mailings.confirm', [
            'mailing' => $mailing,
            'audience' => $this->audience->describe($mailing),
            'count' => $this->audience->count($mailing),
            'content' => $this->fingerprint($mailing),
            'edition' => $editions->active(),
        ]);
    }

    public function send(SendMailingRequest $request, Mailing $mailing): RedirectResponse
    {
        if (! $mailing->isDraft()) {
            return $this->alreadySent($mailing);
        }

        $shown = (int) $request->validated('count');
        $count = $this->audience->count($mailing);
        $again = to_route('panel.mailings.confirm', $mailing);

        if (! hash_equals($this->fingerprint($mailing), $request->validated('content'))) {
            return $again->with('error', 'De mailing is intussen aangepast. Er is niets verstuurd; controleer hem opnieuw.');
        }

        if ($count !== $shown) {
            return $again->with('error', "Het aantal ontvangers is veranderd van {$shown} naar {$count}. Er is niets verstuurd.");
        }

        if ($count === 0) {
            return $again->with('error', 'Er is niemand om naar te versturen.');
        }

        if (trim($request->validated('confirmation')) !== (string) $count) {
            return $again->withErrors(['confirmation' => "Typ precies {$count} om te bevestigen. Er is niets verstuurd."]);
        }

        // Someone can sign up or opt out between the count above and the snapshot: then roll back.
        DB::transaction(function () use ($mailing, $count): void {
            if ($this->sender->start($mailing) !== $count) {
                throw ValidationException::withMessages([
                    'confirmation' => 'Het aantal ontvangers veranderde tijdens het versturen. Er is niets verstuurd.',
                ])->redirectTo(route('panel.mailings.confirm', $mailing));
            }
        });

        return to_route('panel.mailings.show', $mailing)
            ->with('success', "De mailing staat klaar voor {$count} ".($count === 1 ? 'adres' : 'adressen').' en wordt nu verstuurd.');
    }

    public function pause(Mailing $mailing): RedirectResponse
    {
        return $this->result($mailing, $this->sender->pause($mailing), 'De mailing is gepauzeerd.', 'Deze mailing wordt niet verstuurd, dus er is niets te pauzeren.');
    }

    public function resume(Mailing $mailing): RedirectResponse
    {
        return $this->result($mailing, $this->sender->resume($mailing), 'De mailing wordt weer verstuurd.', 'Deze mailing was niet gepauzeerd.');
    }

    public function retry(Mailing $mailing): RedirectResponse
    {
        $count = $this->sender->retryFailed($mailing);

        return $this->result($mailing, $count > 0, "Mislukte mails die opnieuw worden geprobeerd: {$count}.", 'Er zijn geen mislukte mails om opnieuw te proberen.');
    }

    private function result(Mailing $mailing, bool $done, string $success, string $failure): RedirectResponse
    {
        return to_route('panel.mailings.show', $mailing)->with($done ? 'success' : 'error', $done ? $success : $failure);
    }

    private function alreadySent(Mailing $mailing): RedirectResponse
    {
        return to_route('panel.mailings.show', $mailing)->with('error', 'Deze mailing is al verstuurd of wordt verstuurd.');
    }

    /** Changes when anything the confirmation page showed about the mailing changes. */
    private function fingerprint(Mailing $mailing): string
    {
        return hash('sha256', (string) json_encode([
            $mailing->subject, $mailing->body, $mailing->button_label, $mailing->button_url,
            $mailing->audience->value, $mailing->event_id, $mailing->exclude_current,
        ]));
    }
}
