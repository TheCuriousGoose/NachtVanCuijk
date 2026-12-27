<?php

namespace App\Http\Controllers\Panel\Mail;

use App\Enums\MailingAudience;
use App\Enums\MailingRecipientStatus;
use App\Http\Controllers\Concerns\SendsTestMail;
use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Mail\MailingRequest;
use App\Http\Requests\Panel\Mail\TestMailRequest;
use App\Mail\MailingMail;
use App\Models\Mailing;
use App\Models\MailOptOut;
use App\Services\Editions\CurrentEdition;
use App\Services\Mail\Audience;
use App\Services\Mail\MailingSender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Writing mailings and following how they went. Sending is in MailingDeliveryController. */
class MailingController extends Controller
{
    use SendsTestMail;

    private const PER_PAGE = 25;

    private const NOT_A_DRAFT = 'Alleen een concept kan worden gewijzigd of verwijderd. Maak een kopie om de tekst opnieuw te gebruiken.';

    public function __construct(private readonly Audience $audience, private readonly MailingSender $sender) {}

    public function index(): View
    {
        return view('panel.mail.mailings.index', [
            'mailings' => Mailing::query()
                ->withCount([
                    'recipients',
                    'recipients as sent_count' => fn ($query) => $query->where('status', MailingRecipientStatus::Sent),
                    'recipients as failed_count' => fn ($query) => $query->where('status', MailingRecipientStatus::Failed),
                ])
                ->latest('id')
                ->paginate(self::PER_PAGE),
            'optOuts' => MailOptOut::query()->count(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new Mailing(['audience' => MailingAudience::Previous, 'body' => "Hoi {voornaam},\n\n"]));
    }

    public function store(MailingRequest $request): RedirectResponse
    {
        $mailing = Mailing::query()->create($request->mailing() + ['created_by' => $request->user()->getKey()]);

        return to_route('panel.mailings.show', $mailing)
            ->with('success', 'Het concept is opgeslagen. Controleer het voorbeeld en stuur jezelf een test.');
    }

    public function show(Mailing $mailing): View
    {
        $data = ['mailing' => $mailing, 'audience' => $this->audience->describe($mailing)];

        if ($mailing->isDraft()) {
            $data['count'] = $this->audience->count($mailing);
        } else {
            $data['counts'] = $mailing->recipientCounts();
            $data['failed'] = $mailing->recipients()
                ->where('status', MailingRecipientStatus::Failed)
                ->orderBy('id')
                ->paginate(self::PER_PAGE);
        }

        // The same view as the real mail, without a working unsubscribe link.
        return view('panel.mail.mailings.show', $data + ['preview' => (new MailingMail($mailing))->render()]);
    }

    public function edit(Mailing $mailing): View|RedirectResponse
    {
        return $mailing->isDraft() ? $this->form($mailing) : $this->refuse($mailing);
    }

    public function update(MailingRequest $request, Mailing $mailing): RedirectResponse
    {
        if (! $this->sender->whileDraft($mailing, fn (Mailing $draft) => $draft->update($request->mailing()))) {
            return $this->refuse($mailing);
        }

        return to_route('panel.mailings.show', $mailing)->with('success', 'Het concept is opgeslagen.');
    }

    public function destroy(Mailing $mailing): RedirectResponse
    {
        if (! $this->sender->whileDraft($mailing, fn (Mailing $draft) => $draft->delete())) {
            return $this->refuse($mailing);
        }

        return to_route('panel.mailings.index')->with('success', 'Het concept is verwijderd.');
    }

    public function duplicate(Request $request, Mailing $mailing): RedirectResponse
    {
        return to_route('panel.mailings.edit', $mailing->duplicate($request->user()))
            ->with('success', 'Dit is een nieuw concept met dezelfde inhoud.');
    }

    public function test(TestMailRequest $request, Mailing $mailing): RedirectResponse
    {
        return $this->sendTestMail($request->validated('email'), new MailingMail($mailing));
    }

    private function form(Mailing $mailing): View
    {
        return view('panel.mail.mailings.form', [
            'mailing' => $mailing,
            'audiences' => collect(MailingAudience::cases())->mapWithKeys(fn (MailingAudience $audience) => [$audience->value => $audience->label()]),
            'editions' => app(CurrentEdition::class)->options(),
        ]);
    }

    private function refuse(Mailing $mailing): RedirectResponse
    {
        return to_route('panel.mailings.show', $mailing)->with('error', self::NOT_A_DRAFT);
    }
}
