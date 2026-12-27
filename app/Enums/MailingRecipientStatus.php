<?php

namespace App\Enums;

enum MailingRecipientStatus: string
{
    case Pending = 'pending';
    case Sent = 'sent';
    case Failed = 'failed';

    /** Not sent on purpose: the address opted out after the mailing was started. */
    case Skipped = 'skipped';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'In de wachtrij',
            self::Sent => 'Verstuurd',
            self::Failed => 'Mislukt',
            self::Skipped => 'Overgeslagen',
        };
    }
}
