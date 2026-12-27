<?php

namespace App\Services\System;

use App\Models\Classroom;
use App\Models\ContactMessage;
use App\Models\Event;
use App\Services\Editions\CurrentEdition;
use App\Services\Mail\MailSettings;
use App\Services\Mail\SchedulerHeartbeat;
use Illuminate\Support\Collection;

/**
 * What an organiser should look at, each with a link to where it can be solved.
 *
 * @phpstan-type Item array{text: string, url: string, link: string}
 */
class Attention
{
    public function __construct(private readonly CurrentEdition $editions) {}

    /**
     * About the edition on the dashboard.
     *
     * @param  Collection<int, Classroom>  $classrooms  with their occupancy in this edition
     * @return list<Item>
     */
    public function edition(Event $edition, Collection $classrooms, int $failedMails): array
    {
        $active = $this->editions->active();
        $items = [];

        // The checks on dates and signups are about the edition on the website, not one that is being prepared.
        if ($active === null) {
            $items[] = $this->item('Er is geen actieve editie: de website toont geen datum en niemand kan zich inschrijven.', 'panel.events.index', 'Naar edities');
        } elseif (! $edition->is($active)) {
            // The switcher says that this one is not on the website.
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
                $failedMails === 1 ? 'Bij 1 aanmelding is de bevestigingsmail mislukt.' : "Bij {$failedMails} aanmeldingen is de bevestigingsmail mislukt.",
                'panel.signups.index',
                'Bekijk ze',
                ['event' => $edition->getKey(), 'confirmation' => 'failed'],
            );
        }

        // A room with capacity 0 is out of use, not full, unless someone is still in it.
        $full = $classrooms->filter(fn (Classroom $classroom) => $classroom->isFull() && ($classroom->capacity > 0 || $classroom->signups_count > 0));

        if ($full->isNotEmpty()) {
            $items[] = $this->item(($full->count() === 1 ? 'Vol lokaal: ' : 'Volle lokalen: ').$full->implode('number', ', ').'.', 'panel.classrooms.index', 'Naar klaslokalen');
        }

        return $items;
    }

    /** @return list<Item> Messages nobody has read yet and mail problems, whatever the edition. */
    public function general(): array
    {
        $items = [];
        $unread = ContactMessage::query()->unread()->count();

        if ($unread > 0) {
            $items[] = $this->item($unread === 1 ? 'Er is 1 ongelezen bericht.' : "Er zijn {$unread} ongelezen berichten.", 'panel.messages.index', 'Naar berichten');
        }

        if (! MailSettings::delivers()) {
            $items[] = $this->item('E-mail wordt niet echt verstuurd (mailer "'.config('mail.default').'").', 'panel.settings.index', 'Naar e-mail');
        }

        if (! SchedulerHeartbeat::ranRecently()) {
            $items[] = $this->item('De planner loopt niet: mailings blijven in de wachtrij staan.', 'panel.settings.index', 'Naar e-mail');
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
