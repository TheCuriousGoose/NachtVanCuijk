<?php

namespace App\Services\Editions;

use App\Models\Event;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;

/**
 * The one place that decides which edition is meant. The editions are read once per request or queued
 * job, when somebody first asks. Writing a signup does not use this: it reads the edition again, locked.
 */
class CurrentEdition
{
    /** Session key of the edition the organiser chose in the panel. */
    private const CHOICE = 'panel_edition';

    /** @var Collection<int, Event>|null */
    private ?Collection $editions = null;

    public function __construct(private readonly Session $session) {}

    /** The edition on the website: the active one with the latest start. */
    public function active(): ?Event
    {
        return $this->all()->firstWhere('is_active', true);
    }

    /** The edition the organiser works in: the chosen one while it exists, else the active or the latest one. */
    public function forPanel(): ?Event
    {
        $chosen = $this->session->get(self::CHOICE);

        return ($chosen === null ? null : $this->all()->find($chosen)) ?? $this->active() ?? $this->all()->first();
    }

    public function choose(Event $event): void
    {
        $this->session->put(self::CHOICE, $event->getKey());
    }

    /** @return Collection<int, Event> Newest first. */
    public function all(): Collection
    {
        return $this->editions ??= Event::query()->latestFirst()->get();
    }

    /** @return SupportCollection<int, string> Every edition for a select, newest first. */
    public function options(): SupportCollection
    {
        return $this->all()->toBase()->mapWithKeys(fn (Event $event) => [$event->getKey() => $event->select_label]);
    }

    /** After an edition was activated, saved or deleted. */
    public function forget(): void
    {
        $this->editions = null;
    }
}
