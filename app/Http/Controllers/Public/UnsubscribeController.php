<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\MailingRecipient;
use App\Models\MailOptOut;
use Illuminate\Contracts\View\View;

/** Reached through the signed link in a mailing; no login. */
class UnsubscribeController extends Controller
{
    /** Never opts out by itself: mail scanners open links too. */
    public function show(MailingRecipient $recipient): View
    {
        return view('pages.unsubscribe', ['done' => MailOptOut::covers($recipient->email)]);
    }

    /** The button on the page, and the one-click request of mail programs (RFC 8058: no redirect). */
    public function store(MailingRecipient $recipient): View
    {
        MailOptOut::add($recipient->email);

        return view('pages.unsubscribe', ['done' => true]);
    }
}
