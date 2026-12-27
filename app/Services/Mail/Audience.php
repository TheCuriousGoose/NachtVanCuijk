<?php

namespace App\Services\Mail;

use App\Enums\MailingAudience;
use App\Models\Mailing;
use App\Models\MailOptOut;
use App\Models\Signup;
use App\Services\Editions\CurrentEdition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Who a mailing goes to. */
class Audience
{
    public function __construct(private readonly CurrentEdition $editions) {}

    /** The number of mails that would be sent right now. */
    public function count(Mailing $mailing): int
    {
        return $this->recipients($mailing)->count();
    }

    /**
     * The audience with invalid addresses left out.
     *
     * @return Collection<int, array{email: string, first_name: string}>
     */
    public function recipients(Mailing $mailing): Collection
    {
        return $this->query($mailing)->toBase()->get()
            ->map(fn (object $row) => [
                'email' => mb_strtolower(trim((string) $row->email)),
                'first_name' => mb_substr(trim((string) $row->first_name), 0, 255),
            ])
            ->filter(fn (array $row) => filter_var($row['email'], FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE) !== false)
            // Spaces around an address can still make two database groups for one mailbox.
            ->keyBy('email')
            ->values();
    }

    /** The audience in a sentence. */
    public function describe(Mailing $mailing): string
    {
        $who = match ($mailing->audience) {
            MailingAudience::Previous => 'Iedereen die zich voor een eerdere editie heeft ingeschreven',
            MailingAudience::Consented => 'Iedereen die op de hoogte wil blijven',
            MailingAudience::Edition => $mailing->event
                ? 'Iedereen die zich voor '.$mailing->event->name.' heeft ingeschreven'
                : 'Niemand: de gekozen editie bestaat niet meer',
        };

        $current = $this->editions->active();

        return $current !== null && $this->leavesOut($mailing, $current->id)
            ? $who.', behalve wie al voor '.$current->name.' is ingeschreven'
            : $who;
    }

    /**
     * One row per lower-cased address: "email" and the "first_name" of its latest signup. The database
     * cannot judge whether an address is valid, so use count() for numbers shown to people.
     *
     * @return Builder<Signup>
     */
    private function query(Mailing $mailing): Builder
    {
        $current = $this->editions->active();
        $candidates = Signup::query();

        match ($mailing->audience) {
            MailingAudience::Previous => $candidates->when($current, fn (Builder $query) => $query->where('event_id', '!=', $current->id)),
            MailingAudience::Consented => $candidates->where('wants_updates', true),
            // A missing event_id matches nothing.
            MailingAudience::Edition => $candidates->where('event_id', $mailing->event_id),
        };

        if ($current !== null && $this->leavesOut($mailing, $current->id)) {
            $candidates->whereNotIn(DB::raw('lower(email)'), Signup::query()->where('event_id', $current->id)->selectRaw('lower(email)'));
        }

        $latest = $candidates
            ->whereNotIn(DB::raw('lower(email)'), MailOptOut::query()->select('email'))
            ->selectRaw('max(id)')
            ->groupByRaw('lower(email)');

        return Signup::query()
            ->select(['id', 'first_name'])
            ->selectRaw('lower(email) as email')
            ->whereIn('id', $latest)
            ->orderBy('id');
    }

    /** Whether those who signed up for the current edition are skipped. Never for a mailing to that edition. */
    private function leavesOut(Mailing $mailing, int $currentId): bool
    {
        return $mailing->exclude_current
            && ($mailing->audience !== MailingAudience::Edition || $mailing->event_id !== $currentId);
    }
}
