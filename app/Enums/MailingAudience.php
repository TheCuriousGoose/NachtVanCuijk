<?php

namespace App\Enums;

enum MailingAudience: string
{
    case Previous = 'previous';

    case Consented = 'consented';

    case Event = 'edition';

    public function label(): string
    {
        return match ($this) {
            self::Previous => 'Eerdere bezoekers',
            self::Consented => 'Alleen met toestemming',
            self::Event => 'Eén editie',
        };
    }
}
