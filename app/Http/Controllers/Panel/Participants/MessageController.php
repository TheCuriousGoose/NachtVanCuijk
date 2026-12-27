<?php

namespace App\Http\Controllers\Panel\Participants;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MessageController extends Controller
{
    private const PER_PAGE = 25;

    public function index(): View
    {
        return view('panel.participants.messages.index', [
            'messages' => ContactMessage::query()->latest()->latest('id')->paginate(self::PER_PAGE),
            'unread' => ContactMessage::query()->unread()->count(),
        ]);
    }

    public function show(ContactMessage $contactMessage): View
    {
        if ($contactMessage->read_at === null) {
            $contactMessage->update(['read_at' => now()]);
        }

        return view('panel.participants.messages.show', ['contactMessage' => $contactMessage->load('event')]);
    }

    public function answered(Request $request, ContactMessage $contactMessage): RedirectResponse
    {
        $answered = $request->boolean('answered');
        $contactMessage->update(['answered_at' => $answered ? $contactMessage->answered_at ?? now() : null]);

        return to_route('panel.messages.show', $contactMessage->id)->with('success', $answered
            ? 'Gemarkeerd als beantwoord.'
            : 'Het bericht staat weer als niet beantwoord.');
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
