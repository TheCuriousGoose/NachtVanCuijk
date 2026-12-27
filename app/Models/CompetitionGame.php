<?php

namespace App\Models;

use App\Models\Concerns\HasUploadedImage;
use Database\Factories\CompetitionGameFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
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

    /** @return BelongsToMany<Signup, $this> */
    public function signups(): BelongsToMany
    {
        return $this->belongsToMany(Signup::class)->withTimestamps();
    }
}
