<?php

namespace App\Enums;

/** The public pages an organiser can build from blocks. */
enum BlockPage: string
{
    case Home = 'home';
    case About = 'about';
    case Charity = 'make-a-wish';
    case Contact = 'contact';

    public function label(): string
    {
        return match ($this) {
            self::Home => 'Home',
            self::About => 'Over ons',
            self::Charity => 'Make-A-Wish',
            self::Contact => 'Contact',
        };
    }
}
