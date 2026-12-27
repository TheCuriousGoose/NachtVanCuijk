<?php

namespace App\Enums;

/** Who a mailing is for. Opted-out and invalid addresses are never included. */
enum MailingAudience: string
{
    /** Signups of every edition except the current one. */
    case Previous = 'previous';

    /** Everyone who ticked "keep me informed". */
    case Consented = 'consented';

    /** The signups of one edition (mailings.event_id). */
    case Edition = 'edition';

    public function label(): string
    {
        return match ($this) {
            self::Previous => 'Eerdere bezoekers',
            self::Consented => 'Alleen met toestemming',
            self::Edition => 'Eén editie',
        };
    }
}
