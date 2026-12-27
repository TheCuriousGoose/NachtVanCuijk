<?php

namespace App\Http\Controllers\Panel\Mail;

use App\Enums\MailingAudience;
use App\Models\Mailing;
use App\Services\Editions\CurrentEdition;

/** Who a mailing goes to, in a sentence. */
trait DescribesAudience
{
    private function describeAudience(Mailing $mailing): string
    {
        $current = app(CurrentEdition::class)->active();

        $who = match ($mailing->audience) {
            MailingAudience::Previous => 'Iedereen die zich voor een eerdere editie heeft ingeschreven',
            MailingAudience::Consented => 'Iedereen die op de hoogte wil blijven',
            MailingAudience::Edition => $mailing->event
                ? 'Iedereen die zich voor '.$mailing->event->name.' heeft ingeschreven'
                : 'Niemand: de gekozen editie bestaat niet meer',
        };

        $isCurrentEdition = $mailing->audience === MailingAudience::Edition && $mailing->event_id === $current?->id;

        return $mailing->exclude_current && $current !== null && ! $isCurrentEdition
            ? $who.', behalve wie al voor '.$current->name.' is ingeschreven'
            : $who;
    }
}
