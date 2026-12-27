<?php

namespace App\Enums;

/** The public pages an organiser can build from blocks. The value names the view in resources/views/pages. */
enum BlockPage: string
{
    case Home = 'home';
    case About = 'about';
    case Charity = 'make-a-wish';
    case Contact = 'contact';
    case Signup = 'signup';
    case Confirmation = 'confirmation';
    case Competitions = 'competitions';
    case Terms = 'terms';

    public function label(): string
    {
        return match ($this) {
            self::Home => 'Home',
            self::About => 'Over ons',
            self::Charity => 'Make-A-Wish',
            self::Contact => 'Contact',
            self::Signup => 'Inschrijven',
            self::Confirmation => 'Bevestiging',
            self::Competitions => 'Competities',
            self::Terms => 'Algemene voorwaarden',
        };
    }

    /** The title of the browser tab; the home page has only the name of the site. */
    public function title(): ?string
    {
        return match ($this) {
            self::Home => null,
            self::Confirmation => 'Bedankt',
            default => $this->label(),
        };
    }

    /**
     * A page a visitor cannot do without: the forms, the confirmation and the terms. It shows the
     * standard content when an edition has no blocks for it at all.
     */
    public function needsContent(): bool
    {
        return in_array($this, [self::Signup, self::Confirmation, self::Competitions, self::Terms], true);
    }
}
