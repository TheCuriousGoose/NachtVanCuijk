<?php

namespace App\Http\Controllers;

use App\Enums\BlockPage;
use App\Http\Requests\StoreContactMessageRequest;
use App\Mail\ContactMessageReceived;
use App\Models\ContactMessage;
use App\Services\CurrentEdition;
use App\Services\EventPage;
use App\Services\SiteSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class ContactController extends Controller
{
    private const SENT = 'Bedankt, je bericht is verstuurd.';

    public function show(EventPage $page, CurrentEdition $editions): View
    {
        return $page->view(BlockPage::Contact, $editions->active());
    }

    public function store(StoreContactMessageRequest $request, CurrentEdition $editions): RedirectResponse
    {
        // A program that fills in the hidden field gets the same answer as a visitor.
        if (! $request->filledByProgram()) {
            $message = ContactMessage::create($request->messageAttributes() + ['event_id' => $editions->active()?->getKey()]);

            $this->notifyOrganisation($message);
        }

        return redirect()->route('contact')->with('contact_status', self::SENT);
    }

    /** The message is stored already, so a mail problem is only logged and the visitor sees nothing of it. */
    private function notifyOrganisation(ContactMessage $message): void
    {
        $addresses = app(SiteSettings::class)->contactAddresses();

        if ($addresses === []) {
            return;
        }

        try {
            Mail::to($addresses)->send(new ContactMessageReceived($message));
        } catch (Throwable $exception) {
            // Mail server messages often quote addresses, so only the type is logged.
            Log::error('Contact message notification failed.', [
                'contact_message_id' => $message->getKey(),
                'exception' => $exception::class,
                'code' => $exception->getCode(),
            ]);
        }
    }
}
