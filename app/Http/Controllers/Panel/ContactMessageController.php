<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** The messages of the contact page. */
class ContactMessageController extends Controller
{
    private const PER_PAGE = 25;

    public function index(): View
    {
        return view('panel.messages.index', [
            'messages' => ContactMessage::query()->latest()->latest('id')->paginate(self::PER_PAGE),
            'unread' => ContactMessage::query()->unread()->count(),
        ]);
    }

    /** Opening a message marks it as read. */
    public function show(ContactMessage $contactMessage): View
    {
        if ($contactMessage->read_at === null) {
            $contactMessage->update(['read_at' => now()]);
        }

        return view('panel.messages.show', ['contactMessage' => $contactMessage->load('event')]);
    }

    public function unread(ContactMessage $contactMessage): RedirectResponse
    {
        $contactMessage->update(['read_at' => null]);

        return to_route('panel.messages.index')->with('success', "Het bericht van {$contactMessage->name} is weer ongelezen.");
    }

    public function destroy(ContactMessage $contactMessage): RedirectResponse
    {
        $contactMessage->delete();

        return to_route('panel.messages.index')->with('success', "Het bericht van {$contactMessage->name} is verwijderd.");
    }
}
