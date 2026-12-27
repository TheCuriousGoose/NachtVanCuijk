<?php

namespace App\Models;

use App\Models\Concerns\FlushesPublicContent;
use App\Models\Concerns\HasUploadedImage;
use Database\Factories\CompetitionGameFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['title', 'image_path'])]
class CompetitionGame extends Model
{
    use FlushesPublicContent;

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

    /** @return BelongsToMany<Event, $this> */
    public function events(): BelongsToMany
    {
        return $this->belongsToMany(Event::class)->withTimestamps();
    }

    /**
     * Also the games an event no longer offers but that still have entries.
     *
     * @param  Builder<CompetitionGame>  $query
     */
    #[Scope]
    protected function ofEvent(Builder $query, Event $event): void
    {
        $query->where(fn (Builder $game) => $game
            ->whereHas('events', fn (Builder $events) => $events->where('events.id', $event->getKey()))
            ->orWhereHas('signups', fn (Builder $signups) => $signups->where('signups.event_id', $event->getKey())));
    }

    /** @return BelongsToMany<Signup, $this> */
    public function signups(): BelongsToMany
    {
        return $this->belongsToMany(Signup::class)->withTimestamps();
    }
}
