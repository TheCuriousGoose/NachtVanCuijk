<?php

namespace App\Services\System;

use App\Models\Classroom;
use App\Models\ContactMessage;
use App\Models\Event;
use App\Services\Editions\CurrentEdition;
use App\Services\Mail\MailSettings;
use App\Services\Mail\SchedulerHeartbeat;
use App\Services\Settings\SiteSettings;
use Illuminate\Support\Collection;

/** @phpstan-type Item array{text: string, url: string, link: string} */
class DashboardWarnings
{
    public function __construct(
        private readonly CurrentEdition $editions,
        private readonly SiteSettings $settings,
    ) {}

    /**
     * @param  Collection<int, Classroom>  $classrooms
     * @return list<Item>
     */
    public function forEvent(Event $edition, Collection $classrooms, int $failedMails): array
    {
        $active = $this->editions->active();
        $items = [];

        // Dates and signups are only checked for the edition on the website.
        if ($active === null) {
            $items[] = $this->item('Er is geen actieve editie: de website toont geen datum en niemand kan zich inschrijven.', 'panel.events.index', 'Naar edities');
        } elseif (! $edition->is($active)) {
        } elseif ($edition->hasPassed()) {
            $items[] = $this->item(
                $edition->signups_open ? 'De actieve editie is voorbij en de inschrijving staat nog open.' : 'De actieve editie is voorbij.',
                'panel.events.index',
                'Naar edities',
            );
        } elseif (! $edition->signups_open) {
            $items[] = $this->item('De inschrijving is gesloten.', 'panel.events.index', 'Naar edities');
        }

        if ((int) $classrooms->sum('capacity') === 0) {
            $items[] = $this->item('Er zijn geen lokalen met plekken: deelnemers kunnen zich niet inschrijven.', 'panel.classrooms.index', 'Naar klaslokalen');
        }

        if ($failedMails > 0) {
            $items[] = $this->item(
                $failedMails === 1 ? 'Bij 1 inschrijving is de bevestigingsmail mislukt.' : "Bij {$failedMails} inschrijvingen is de bevestigingsmail mislukt.",
                'panel.signups.index',
                'Bekijk ze',
                ['event' => $edition->getKey(), 'confirmation' => 'failed'],
            );
        }

        // Capacity 0 is a room out of use, not a full one.
        $full = $classrooms->filter(fn (Classroom $classroom) => $classroom->isFull() && ($classroom->capacity > 0 || $classroom->signups_count > 0));

        if ($full->isNotEmpty()) {
            $items[] = $this->item(($full->count() === 1 ? 'Vol lokaal: ' : 'Volle lokalen: ').$full->implode('number', ', ').'.', 'panel.classrooms.index', 'Naar klaslokalen');
        }

        return $items;
    }

    /** @return list<Item> */
    public function general(): array
    {
        $items = [];
        $unread = ContactMessage::query()->unread()->count();

        if ($unread > 0) {
            $items[] = $this->item($unread === 1 ? 'Er is 1 ongelezen bericht.' : "Er zijn {$unread} ongelezen berichten.", 'panel.messages.index', 'Naar berichten');
        }

        if ($this->settings->contactAddresses() === []) {
            $items[] = $this->item('Niemand krijgt een e-mail bij een bericht van de contactpagina. Ze staan alleen bij Berichten.', 'panel.settings.general', 'Adres invullen');
        }

        if (! MailSettings::delivers()) {
            $items[] = $this->item('E-mails komen nu niet aan: de website verstuurt ze niet echt.', 'panel.settings.index', 'Meer uitleg');
        }

        if (! SchedulerHeartbeat::ranRecently()) {
            $items[] = $this->item('Mailings worden nu niet verstuurd: de planner op de server draait niet.', 'panel.settings.index', 'Meer uitleg');
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return Item
     */
    private function item(string $text, string $route, string $link, array $parameters = []): array
    {
        return ['text' => $text, 'url' => route($route, $parameters), 'link' => $link];
    }
}
