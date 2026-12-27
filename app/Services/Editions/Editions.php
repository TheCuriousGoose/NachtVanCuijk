<?php

namespace App\Services\Editions;

use App\Models\CompetitionGame;
use App\Models\Event;
use App\Services\Content\PageBlocks;
use App\Services\Settings\SiteSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** Making, changing and removing editions. */
class Editions
{
    private const ACTIVE_CANNOT_BE_DELETED = 'De actieve editie kan niet worden verwijderd. Activeer eerst een andere editie.';

    public function __construct(
        private readonly PageBlocks $pages,
        private readonly CurrentEdition $current,
        private readonly SiteSettings $settings,
    ) {}

    public function latest(): ?Event
    {
        return $this->current->all()->first();
    }

    /**
     * The starting values of a new edition: the price and the end time of the latest one. The location
     * is the one chosen in the settings, or else that of the latest edition.
     */
    public function draft(): Event
    {
        $latest = $this->latest();

        return new Event([
            'snack_car_price' => $latest->snack_car_price ?? 0,
            // Only the time of day is shown; it is put behind the new start.
            'ends_at' => $latest?->ends_at,
            'location_name' => $this->settings->chosen('location_name') ?? $latest?->location_label ?? $this->settings->locationName(),
            'location_address' => $this->settings->chosen('location_address') ?? $latest?->address_label ?? $this->settings->locationAddress(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>  $gameIds
     * @param  string|null  $copyPagesFrom  an edition id, "default" for the standard pages, or null for the latest edition
     */
    public function create(array $attributes, array $gameIds, ?string $copyPagesFrom): Event
    {
        return DB::transaction(function () use ($attributes, $gameIds, $copyPagesFrom): Event {
            // Decided before the new edition exists: without a choice the latest one is copied.
            $choice = $copyPagesFrom ?? Event::query()->latestFirst()->first()?->getKey() ?? 'default';
            $source = $choice === 'default' ? null : Event::query()->find((int) $choice);

            $event = Event::create($attributes);
            $event->competitionGames()->sync($gameIds);
            $source ? $this->pages->copy($source, $event) : $this->pages->createDefaults($event);

            return $event;
        });
    }

    /**
     * A game with entries in this edition stays with it, so those entries are not lost from view.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<int>  $gameIds
     * @return Collection<int, CompetitionGame> the games that could not be taken away
     */
    public function update(Event $event, array $attributes, array $gameIds): Collection
    {
        return DB::transaction(function () use ($event, $attributes, $gameIds): Collection {
            $event->update($attributes);

            $removed = array_diff($event->competitionGames()->allRelatedIds()->all(), $gameIds);
            $kept = CompetitionGame::query()
                ->whereKey($removed)
                ->whereHas('signups', fn (Builder $signups) => $signups->where('signups.event_id', $event->getKey()))
                ->orderBy('id')
                ->get();

            $event->competitionGames()->sync([...$gameIds, ...$kept->modelKeys()]);

            return $kept;
        });
    }

    /** @return string|null why the edition was not deleted, or null when it was */
    public function delete(Event $event): ?string
    {
        if ($event->is_active) {
            return self::ACTIVE_CANNOT_BE_DELETED;
        }

        if (($reason = $this->reasonToKeep($event)) !== null) {
            return $reason;
        }

        // The blocks go with the edition; their photos only when no other edition shows them.
        $images = $this->pages->imagesOfEvent($event);

        try {
            // The condition keeps an edition that was activated in the meantime.
            $deleted = Event::query()->whereKey($event->getKey())->where('is_active', false)->delete();
        } catch (QueryException $exception) {
            // A foreign key refuses the delete when a record arrived after the check above.
            return $this->reasonToKeep($event) ?? throw $exception;
        }

        if ($deleted === 0) {
            return self::ACTIVE_CANNOT_BE_DELETED;
        }

        $this->current->forget();
        $this->pages->release($images);

        return null;
    }

    private function reasonToKeep(Event $event): ?string
    {
        return $event->signups()->exists()
            ? 'Deze editie heeft aanmeldingen en kan daarom niet worden verwijderd.'
            : null;
    }
}
