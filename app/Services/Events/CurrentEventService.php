<?php

namespace App\Services\Events;

use App\Models\Event;
use App\Services\Cache\PublicContentCache;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;

/** Writing a signup does not use this: it reads the event again, locked. */
class CurrentEventService
{
    private const CHOICE = 'panel_event';

    /** @var Collection<int, Event>|null */
    private ?Collection $events = null;

    public function __construct(private readonly Session $session, private readonly PublicContentCache $content) {}

    public function active(): ?Event
    {
        return $this->all()->firstWhere('is_active', true);
    }

    public function forPanel(): ?Event
    {
        $chosen = $this->session->get(self::CHOICE);

        return ($chosen === null ? null : $this->all()->find($chosen)) ?? $this->active() ?? $this->all()->first();
    }

    public function choose(Event $event): void
    {
        $this->session->put(self::CHOICE, $event->getKey());
    }

    /** @return Collection<int, Event> */
    public function all(): Collection
    {
        return $this->events ??= $this->content->models('events', Event::query()->latestFirst());
    }

    /** @return SupportCollection<int, string> */
    public function options(): SupportCollection
    {
        return $this->all()->toBase()->mapWithKeys(fn (Event $event) => [$event->getKey() => $event->select_label]);
    }

    public function forget(): void
    {
        $this->events = null;
    }
}
