<?php

namespace App\Enums;

use App\Support\Content\SitePage;

enum StandardPage: string implements SitePage
{
    case Home = 'home';
    case About = 'about';
    case MakeAWish = 'make-a-wish';
    case Contact = 'contact';
    case Signup = 'signup';
    case Confirmation = 'confirmation';
    case Competitions = 'competitions';
    case Terms = 'terms';

    public function key(): string
    {
        return $this->value;
    }

    public function path(): string
    {
        return route($this->route(), absolute: false);
    }

    public function label(): string
    {
        return match ($this) {
            self::Home => 'Home',
            self::About => 'Over ons',
            self::MakeAWish => 'Make-A-Wish',
            self::Contact => 'Contact',
            self::Signup => 'Inschrijven',
            self::Confirmation => 'Bevestiging',
            self::Competitions => 'Competities',
            self::Terms => 'Algemene voorwaarden',
        };
    }

    public function title(): ?string
    {
        return match ($this) {
            self::Home => null,
            self::Confirmation => 'Bedankt',
            default => $this->label(),
        };
    }

    public function route(): string
    {
        return match ($this) {
            self::Signup => 'signup.create',
            self::Confirmation => 'signup.confirmation',
            self::Competitions => 'competitions.create',
            default => $this->value,
        };
    }

    public function activeRoutes(): string
    {
        return match ($this) {
            self::Signup => 'signup.*',
            self::Competitions => 'competitions.*',
            default => $this->route(),
        };
    }

    /** @return list<self> */
    public static function linkable(): array
    {
        return [self::Home, self::About, self::Signup, self::Competitions, self::MakeAWish, self::Contact, self::Terms];
    }

    public static function fromLink(string $name): ?self
    {
        $page = self::tryFrom($name);

        return in_array($page, self::linkable(), true) ? $page : null;
    }

    /** @return list<string> */
    public static function linkPaths(): array
    {
        return array_values(array_map(
            fn (self $page) => $page->path(),
            array_filter(self::linkable(), fn (self $page) => $page !== self::Home),
        ));
    }

    public function needsContent(): bool
    {
        return in_array($this, [self::Signup, self::Confirmation, self::Competitions, self::Terms], true);
    }
}
