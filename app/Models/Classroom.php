<?php

namespace App\Models;

use Database\Factories\ClassroomFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

#[Fillable(['number', 'capacity'])]
class Classroom extends Model
{
    /** @use HasFactory<ClassroomFactory> */
    use HasFactory;

    /** @return HasMany<Signup, $this> */
    public function signups(): HasMany
    {
        return $this->hasMany(Signup::class);
    }

    /**
     * Adds signups_count: the number of signups of this classroom for the given event.
     *
     * @param  Builder<Classroom>  $query
     */
    #[Scope]
    protected function withOccupancy(Builder $query, Event $event): void
    {
        $query->withCount([
            'signups' => fn (Builder $signups) => $signups->where('event_id', $event->getKey()),
        ]);
    }

    /** Only meaningful for a classroom loaded with the withOccupancy scope. */
    public function isFull(): bool
    {
        if (! array_key_exists('signups_count', $this->attributes)) {
            throw new LogicException('Load the classroom with withOccupancy($event) before calling isFull().');
        }

        return (int) $this->attributes['signups_count'] >= $this->capacity;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
            'signups_count' => 'integer',
            'total_signups_count' => 'integer',
        ];
    }
}
