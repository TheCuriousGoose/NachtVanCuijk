<?php

namespace App\Enums;

use App\Support\Content\SitePage;

enum BlockType: string
{
    case Hero = 'hero';
    case Facts = 'facts';
    case TextImage = 'text-image';
    case Steps = 'steps';
    case Competitions = 'competitions';
    case Photos = 'photos';
    case Places = 'places';
    case CallToAction = 'call-to-action';
    case Columns = 'columns';
    case Sponsors = 'sponsors';
    case Timeline = 'timeline';
    case ContactForm = 'contact-form';
    case SignupForm = 'signup-form';
    case ConfirmationSummary = 'confirmation-summary';
    case CompetitionForm = 'competition-form';
    case LongText = 'long-text';

    private const BUTTON = ['button_label', 'button_url'];

    private const IMAGE = ['image_path', 'image_alt', 'image_focus'];

    public function label(): string
    {
        return match ($this) {
            self::Hero => 'Openingsfoto',
            self::Facts => 'Feiten',
            self::TextImage => 'Tekst met foto',
            self::Steps => 'Stappen',
            self::Competitions => 'Competities',
            self::Photos => "Foto's",
            self::Places => 'Vrije plekken',
            self::CallToAction => 'Oproep',
            self::Columns => 'Kolommen',
            self::Sponsors => 'Sponsors',
            self::Timeline => 'Tijdlijn',
            self::ContactForm => 'Contactformulier',
            self::SignupForm => 'Inschrijfformulier',
            self::ConfirmationSummary => 'Bevestiging',
            self::CompetitionForm => 'Aanmelden voor competities',
            self::LongText => 'Lange tekst',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Hero => 'De grote foto bovenaan met de titel en de knop.',
            self::Facts => 'Een rij korte weetjes, zoals de tijden of het aantal gamers.',
            self::TextImage => 'Een stuk tekst, met of zonder foto ernaast.',
            self::Steps => 'Genummerde stappen of momenten, met eventueel een tekeningetje.',
            self::Competitions => 'De games van deze editie.',
            self::Photos => 'Een of meer foto\'s bij elkaar.',
            self::Places => 'Hoeveel plekken er nog vrij zijn per lokaal.',
            self::CallToAction => 'Een grote oproep met een knop, alleen zichtbaar als de inschrijving open is.',
            self::Columns => 'Twee of meer onderwerpen naast elkaar, elk met tekst en een link.',
            self::Sponsors => 'De logo\'s van de sponsors.',
            self::Timeline => 'De momenten uit de geschiedenis.',
            self::ContactForm => 'Een formulier waarmee bezoekers een bericht sturen.',
            self::SignupForm => 'Het formulier waarmee bezoekers zich inschrijven.',
            self::ConfirmationSummary => 'Wat iemand na het inschrijven te zien krijgt.',
            self::CompetitionForm => 'Het formulier waarmee deelnemers games kiezen.',
            self::LongText => 'Een tekst met tussenkoppen en lijstjes, zoals de voorwaarden.',
        };
    }

    /** @return list<string> */
    public function fields(): array
    {
        return match ($this) {
            self::Hero, self::TextImage, self::CallToAction => ['title', 'body', ...self::BUTTON, ...self::IMAGE],
            self::Places => ['title', 'body', ...self::BUTTON],
            self::Facts, self::Photos, self::Columns => ['title'],
            self::ContactForm, self::SignupForm, self::ConfirmationSummary, self::CompetitionForm => ['title', 'body', 'button_label'],
            self::LongText => ['title', 'body'],
            self::Steps, self::Competitions, self::Sponsors, self::Timeline => ['title', 'body'],
        };
    }

    /** @return list<string> */
    public function itemFields(): array
    {
        return match ($this) {
            self::Facts => ['title', 'body'],
            self::Steps => ['title', 'body', 'icon'],
            self::Photos => ['title', ...self::IMAGE],
            self::Columns => ['title', 'body', ...self::IMAGE, 'link_label', 'link_url'],
            self::CallToAction => ['title', 'body'],
            default => [],
        };
    }

    public function maxItems(): int
    {
        return match ($this) {
            self::Facts => 8,
            self::Steps => 12,
            self::Photos => 24,
            self::Columns => 6,
            self::CallToAction => 1,
            default => 0,
        };
    }

    public function isFixed(): bool
    {
        return in_array($this, [self::SignupForm, self::ConfirmationSummary, self::CompetitionForm], true);
    }

    /** @return list<self> */
    public static function fixedOn(SitePage $page): array
    {
        return array_values(array_filter(self::cases(), fn (self $type) => $type->isFixed() && $type->allowedOn($page)));
    }

    public function buttonFallback(): ?string
    {
        return match ($this) {
            self::ContactForm => 'Versturen',
            self::SignupForm, self::CompetitionForm => 'Inschrijven',
            self::ConfirmationSummary => 'Terug naar home',
            default => null,
        };
    }

    public function isSingle(): bool
    {
        return in_array($this, [self::Hero, self::Competitions, self::Places, self::Sponsors, self::Timeline, self::ContactForm], true);
    }

    public function allowedOn(SitePage $page): bool
    {
        $fixed = match ($this) {
            self::SignupForm => StandardPage::Signup,
            self::ConfirmationSummary => StandardPage::Confirmation,
            self::CompetitionForm => StandardPage::Competitions,
            default => null,
        };

        if ($fixed !== null) {
            return $page === $fixed;
        }

        // The contact form only posts from its own page.
        if (! $page instanceof StandardPage) {
            return $this !== self::ContactForm;
        }

        // Around a form and on the terms only calm blocks.
        if ($page->needsContent()) {
            return in_array($this, $page === StandardPage::Terms
                ? [self::LongText, self::TextImage]
                : [self::LongText, self::TextImage, self::Photos, self::Columns], true);
        }

        return match ($this) {
            // A standard page cannot lose its hero, so only those that start with a photo get one.
            self::Hero => $page === StandardPage::Home || $page === StandardPage::About,
            self::Sponsors => $page !== StandardPage::MakeAWish,
            self::ContactForm => $page === StandardPage::Contact,
            self::Competitions, self::Places => $page === StandardPage::Home,
            self::Timeline => $page === StandardPage::About,
            default => true,
        };
    }
}
