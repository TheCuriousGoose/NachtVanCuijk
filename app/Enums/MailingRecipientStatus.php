<?php

namespace App\Enums;

enum MailingRecipientStatus: string
{
    case Pending = 'pending';
    case Sent = 'sent';
    case Failed = 'failed';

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
