<?php

namespace App\Http\Controllers\Public;

use App\Enums\StandardPage;
use App\Http\Controllers\Controller;
use App\Models\MailingRecipient;
use App\Models\MailOptOut;
use App\Services\Content\PageService;
use App\Services\Signups\SignupService;
use Illuminate\Contracts\View\View;

class UnsubscribeController extends Controller
{
    // Never opts out by itself: mail scanners open links too.
    public function show(MailingRecipient $recipient): View
    {
        if ($this->isWiped($recipient)) {
            return $this->wipedPage();
        }

        return view('pages.unsubscribe', ['done' => MailOptOut::covers($recipient->email)]);
    }

    // Also the one-click request of mail programs (RFC 8058: answer 200, no redirect).
    public function store(MailingRecipient $recipient): View
    {
        if ($this->isWiped($recipient)) {
            return $this->wipedPage();
        }

        MailOptOut::add($recipient->email);

        return view('pages.unsubscribe', ['done' => true]);
    }

    // The signup was deleted: what is left is a placeholder, not the reader's address.
    private function isWiped(MailingRecipient $recipient): bool
    {
        return str_ends_with($recipient->email, SignupService::ANONYMOUS_DOMAIN);
    }

    private function wipedPage(): View
    {
        return view('pages.unsubscribe', [
            'wiped' => true,
            'contactUrl' => app(PageService::class)->isOnWebsite(StandardPage::Contact) ? route('contact') : null,
        ]);
    }
}
