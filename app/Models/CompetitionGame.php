<?php

namespace App\Models;

use App\Models\Concerns\HasUploadedImage;
use Database\Factories\CompetitionGameFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** image_path is relative to public/, so render it with asset(). */
#[Fillable(['title', 'image_path'])]
class CompetitionGame extends Model
{
    /** @use HasFactory<CompetitionGameFactory> */
    use HasFactory;

    use HasUploadedImage;

    /** @return array<string, string> */
    protected function casts(): array
    {
        // SQL Server returns counts as text.
        return [
            'players_count' => 'integer',
            'entries_count' => 'integer',
        ];
    }

    public function imageColumn(): string
    {
        return 'image_path';
    }

    public function imageFolder(): string
    {
        return 'games';
    }

    /**
     * The editions that offer this game.
     *
     * @return BelongsToMany<Event, $this>
     */
    public function events(): BelongsToMany
    {
        return $this->belongsToMany(Event::class)->withTimestamps();
    }

    /**
     * The games of an edition: those it offers, and those with entries in it although it no longer
     * offers them.
     *
     * @param  Builder<CompetitionGame>  $query
     */
    #[Scope]
    protected function ofEdition(Builder $query, Event $edition): void
    {
        $query->where(fn (Builder $game) => $game
            ->whereHas('events', fn (Builder $events) => $events->where('events.id', $edition->getKey()))
            ->orWhereHas('signups', fn (Builder $signups) => $signups->where('signups.event_id', $edition->getKey())));
    }

    /** @return BelongsToMany<Signup, $this> */
    public function signups(): BelongsToMany
    {
        return $this->belongsToMany(Signup::class)->withTimestamps();
    }
}
