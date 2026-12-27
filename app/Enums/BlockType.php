<?php

namespace App\Enums;

/**
 * The kinds of blocks a page is built from. fields() and itemFields() name the columns of
 * event_blocks and event_block_items that the type uses.
 */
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

    /** One line for the "Blok toevoegen" picker. */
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

    /** @return list<string> Empty when the type has no items. */
    public function itemFields(): array
    {
        return match ($this) {
            self::Facts => ['title', 'body'],
            self::Steps => ['title', 'body', 'icon'],
            // The title of a photo is the caption under it.
            self::Photos => ['title', ...self::IMAGE],
            self::Columns => ['title', 'body', ...self::IMAGE, 'link_label', 'link_url'],
            // The one item is the text used instead once many people have signed up.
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

    /**
     * A fixed block holds the working part of a page, such as a form: the page where it is allowed has
     * exactly one, always visible. It can be moved and its texts changed. Read through
     * App\Support\Content\FixedBlocks.
     */
    public function isFixed(): bool
    {
        return in_array($this, [self::SignupForm, self::ConfirmationSummary, self::CompetitionForm], true);
    }

    /** What the button says when its text is left empty, for the blocks that always have one. */
    public function buttonFallback(): ?string
    {
        return match ($this) {
            self::ContactForm => 'Versturen',
            self::SignupForm, self::CompetitionForm => 'Inschrijven',
            self::ConfirmationSummary => 'Terug naar home',
            default => null,
        };
    }

    /** At most one of these a page. */
    public function isSingle(): bool
    {
        return in_array($this, [self::Hero, self::Competitions, self::Places, self::Sponsors, self::Timeline, self::ContactForm], true);
    }

    public function allowedOn(BlockPage $page): bool
    {
        $fixed = match ($this) {
            self::SignupForm => BlockPage::Signup,
            self::ConfirmationSummary => BlockPage::Confirmation,
            self::CompetitionForm => BlockPage::Competitions,
            default => null,
        };

        if ($fixed !== null) {
            return $page === $fixed;
        }

        // Around a form and on the terms only calm blocks.
        if ($page->needsContent()) {
            return in_array($this, $page === BlockPage::Terms
                ? [self::LongText, self::TextImage]
                : [self::LongText, self::TextImage, self::Photos, self::Columns], true);
        }

        return match ($this) {
            // A hero cannot be removed again, so only the pages that start with a photo get one.
            self::Hero => $page === BlockPage::Home || $page === BlockPage::About,
            self::Sponsors => $page !== BlockPage::Charity,
            self::ContactForm => $page === BlockPage::Contact,
            self::Competitions, self::Places => $page === BlockPage::Home,
            self::Timeline => $page === BlockPage::About,
            default => true,
        };
    }
}
