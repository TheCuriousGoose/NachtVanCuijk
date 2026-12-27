<?php

namespace App\Enums;

/** The public pages an organiser builds from blocks: the one list behind the website and its menus. */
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

    /** The route that shows the page. */
    public function route(): string
    {
        return match ($this) {
            self::Signup => 'signup.create',
            self::Confirmation => 'signup.confirmation',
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
            default => $this->route(),
        };
    }

    /**
     * The pages to link to, in the order they are offered. The confirmation is not one: it only
     * follows a signup.
     *
     * @return list<self>
     */
    public static function linkable(): array
    {
        return [self::Home, self::About, self::Signup, self::Competitions, self::Charity, self::Contact, self::Terms];
    }

    /** The page a menu link "page:<name>" stands for. */
    public static function fromLink(string $name): ?self
    {
        $page = self::tryFrom($name);

        return in_array($page, self::linkable(), true) ? $page : null;
    }

    /** @return list<string> the paths to suggest where an organiser types a link; home is just "/" */
    public static function linkPaths(): array
    {
        return array_values(array_map(
            fn (self $page) => route($page->route(), absolute: false),
            array_filter(self::linkable(), fn (self $page) => $page !== self::Home),
        ));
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
