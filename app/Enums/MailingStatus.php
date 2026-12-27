<?php

namespace App\Enums;

enum MailingStatus: string
{
    case Draft = 'draft';
    case Sending = 'sending';
    case Paused = 'paused';
    case Sent = 'sent';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Concept',
            self::Sending => 'Wordt verstuurd',
            self::Paused => 'Gepauzeerd',
            self::Sent => 'Verstuurd',
        };
    }
}
