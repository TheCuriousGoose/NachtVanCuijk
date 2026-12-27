<?php

namespace App\Enums;

/** The pages of the public site: the one list behind menus and link suggestions. */
enum SitePage: string
{
    case Home = 'home';
    case About = 'about';
    case Signup = 'signup';
    case Competitions = 'competitions';
    case Charity = 'make-a-wish';
    case Contact = 'contact';
    case Terms = 'terms';

    public function label(): string
    {
        return match ($this) {
            self::Home => 'Home',
            self::About => 'Over ons',
            self::Signup => 'Inschrijven',
            self::Competitions => 'Competities',
            self::Charity => 'Make-A-Wish',
            self::Contact => 'Contact',
            self::Terms => 'Algemene voorwaarden',
        };
    }

    public function route(): string
    {
        return match ($this) {
            self::Signup => 'signup.create',
            self::Competitions => 'competitions.create',
            default => $this->value,
        };
    }

    /** The routes on which this page counts as the current one, its sub pages included. */
    public function activeRoutes(): string
    {
        return match ($this) {
            self::Signup => 'signup.*',
            self::Competitions => 'competitions.*',
            default => $this->value,
        };
    }

    /** @return list<string> the paths to suggest where an organiser types a link */
    public static function paths(): array
    {
        return array_values(array_map(
            fn (self $page) => route($page->route(), absolute: false),
            array_filter(self::cases(), fn (self $page) => $page !== self::Home),
        ));
    }
}
