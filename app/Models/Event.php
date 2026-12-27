<?php

namespace App\Models;

use App\Enums\BlockPage;
use App\Services\Editions\CurrentEdition;
use App\Services\Settings\SiteSettings;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/** One edition of the Nacht van Cuijk. */
#[Fillable(['name', 'starts_at', 'ends_at', 'location_name', 'location_address', 'snack_car_price', 'is_active', 'signups_open'])]
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    /** What an edition without its own end time or location gets. */
    public const DEFAULT_END_TIME = '7:00';

    public const DEFAULT_LOCATION_NAME = 'Koning Willem 1 College';

    public const DEFAULT_LOCATION_ADDRESS = 'Jan van Cuijkstraat 52, 5431 GC Cuijk';

    protected $attributes = [
        'snack_car_price' => 0,
        'is_active' => false,
        'signups_open' => true,
    ];

    protected static function booted(): void
    {
        $forget = fn () => app(CurrentEdition::class)->forget();

        static::saved($forget);
        static::deleted($forget);
    }

    /**
     * Newest edition first. The id decides between editions that start at the same time.
     *
     * @param  Builder<Event>  $query
     */
    #[Scope]
    protected function latestFirst(Builder $query): void
    {
        $query->orderByDesc('starts_at')->orderByDesc('id');
    }

    /**
     * Makes this the only active edition. Signups stay with the edition they were made for.
     *
     * @throws ModelNotFoundException when this event no longer exists; nothing changes then.
     */
    public function activate(): void
    {
        DB::transaction(function (): void {
            // Locking every event makes simultaneous activations wait for each other.
            static::query()->lockForUpdate()->pluck('id');

            static::query()->whereKeyNot($this->getKey())->where('is_active', true)->update(['is_active' => false]);

            // Written with a query: this instance may be stale and think it is active already.
            if (static::query()->whereKey($this->getKey())->update(['is_active' => true]) === 0) {
                throw (new ModelNotFoundException)->setModel(static::class, [$this->getKey()]);
            }
        });

        $this->is_active = true;
        $this->syncOriginalAttribute('is_active');

        // The queries above fire no model events.
        app(CurrentEdition::class)->forget();
    }

    /** Whether the day of this edition is over. */
    public function hasPassed(): bool
    {
        return $this->starts_at->isBefore(today());
    }

    /** @return HasMany<Signup, $this> */
    public function signups(): HasMany
    {
        return $this->hasMany(Signup::class);
    }

    /**
     * The games this edition offers.
     *
     * @return BelongsToMany<CompetitionGame, $this>
     */
    public function competitionGames(): BelongsToMany
    {
        return $this->belongsToMany(CompetitionGame::class)->withTimestamps();
    }

    /** @return HasMany<EventBlock, $this> The blocks of the public pages. */
    public function blocks(): HasMany
    {
        return $this->hasMany(EventBlock::class);
    }

    /**
     * The published blocks of one page in order, hidden ones too, with their items.
     *
     * @return HasMany<EventBlock, $this>
     */
    public function pageBlocks(BlockPage $page): HasMany
    {
        return $this->blocks()->with('items')->forPage($page)->ordered();
    }

    /** For example "7:00". */
    protected function formattedEndTime(): Attribute
    {
        return Attribute::get(fn () => $this->ends_at?->format('G:i') ?? self::DEFAULT_END_TIME);
    }

    /** The name of the location, for showing. */
    protected function locationLabel(): Attribute
    {
        return Attribute::get(fn () => $this->location_name ?: app(SiteSettings::class)->locationName());
    }

    /** The address of the location, for showing. */
    protected function addressLabel(): Attribute
    {
        return Attribute::get(fn () => $this->location_address ?: app(SiteSettings::class)->locationAddress());
    }

    /** For example "21 december 2023". */
    protected function formattedDate(): Attribute
    {
        return Attribute::get(fn () => $this->starts_at->locale('nl')->translatedFormat('j F Y'));
    }

    /** For example "17:00". */
    protected function formattedTime(): Attribute
    {
        return Attribute::get(fn () => $this->starts_at->format('H:i'));
    }

    /** For example "Nacht van Cuijk - 21 december 2023", to tell editions apart in a list. */
    protected function selectLabel(): Attribute
    {
        return Attribute::get(fn () => "{$this->name} - {$this->formatted_date}");
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'snack_car_price' => 'decimal:2',
            'is_active' => 'boolean',
            'signups_open' => 'boolean',
            // Counts come back as strings from some SQL Server drivers.
            'signups_count' => 'integer',
        ];
    }
}
