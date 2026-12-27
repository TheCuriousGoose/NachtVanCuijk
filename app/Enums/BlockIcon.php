<?php

namespace App\Enums;

/** The small drawings that can stand above a step. */
enum BlockIcon: string
{
    case Controller = 'controller';
    case Headset = 'headset';
    case Fries = 'friet';
    case Keys = 'toetsen';
    case Can = 'blik';
    case Mouse = 'muis';

    public function label(): string
    {
        return match ($this) {
            self::Controller => 'Controller',
            self::Headset => 'Koptelefoon',
            self::Fries => 'Friet',
            self::Keys => 'Toetsen',
            self::Can => 'Blikje',
            self::Mouse => 'Muis',
        };
    }

    /** Relative to public/, for asset(). */
    public function path(): string
    {
        return "images/textures/ets-{$this->value}.webp";
    }
}
