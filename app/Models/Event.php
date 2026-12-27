<?php

namespace App\Models;

use App\Models\Concerns\FlushesPublicContent;
use App\Services\Cache\PublicContentCache;
use App\Services\Events\CurrentEventService;
use App\Services\Settings\SiteSettings;
use App\Support\Content\SitePage;
use Carbon\CarbonInterface;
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

#[Fillable(['name', 'starts_at', 'ends_at', 'location_name', 'location_address', 'snack_car_price', 'is_active', 'signups_open'])]
class Event extends Model
{
    use FlushesPublicContent;

    /** @use HasFactory<EventFactory> */
    use HasFactory;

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
        $forget = fn () => app(CurrentEventService::class)->forget();

        static::saved($forget);
        static::deleted($forget);
    }

    /** @param Builder<Event> $query */
    #[Scope]
    protected function latestFirst(Builder $query): void
    {
        $query->orderByDesc('starts_at')->orderByDesc('id');
    }

    /** @throws ModelNotFoundException */
    public function activate(): void
    {
        DB::transaction(function (): void {
            // Locking every event makes simultaneous activations wait for each other.
            static::query()->lockForUpdate()->pluck('id');

            static::query()->whereKeyNot($this->getKey())->where('is_active', true)->update(['is_active' => false]);

            // A query: this instance may be stale and think it is active already.
            if (static::query()->whereKey($this->getKey())->update(['is_active' => true]) === 0) {
                throw (new ModelNotFoundException)->setModel(static::class, [$this->getKey()]);
            }
        });

        $this->is_active = true;
        $this->syncOriginalAttribute('is_active');

        // The queries above fire no model events.
        app(CurrentEventService::class)->forget();
        app(PublicContentCache::class)->flush();
    }

    public function endMoment(): CarbonInterface
    {
        if ($this->ends_at !== null) {
            return $this->ends_at;
        }

        $end = $this->starts_at->copy()->setTimeFromTimeString(self::DEFAULT_END_TIME);

        return $end->lessThanOrEqualTo($this->starts_at) ? $end->addDay() : $end;
    }

    public function hasPassed(): bool
    {
        return $this->endMoment()->isPast();
    }

    /** @return HasMany<Signup, $this> */
    public function signups(): HasMany
    {
        return $this->hasMany(Signup::class);
    }

    /** @return BelongsToMany<CompetitionGame, $this> */
    public function competitionGames(): BelongsToMany
    {
        return $this->belongsToMany(CompetitionGame::class)->withTimestamps();
    }

    /** @return HasMany<EventBlock, $this> */
    public function blocks(): HasMany
    {
        return $this->hasMany(EventBlock::class);
    }

    /** @return HasMany<EventBlock, $this> */
    public function pageBlocks(SitePage $page): HasMany
    {
        return $this->blocks()->with('items')->forPage($page)->ordered();
    }

    protected function formattedEndTime(): Attribute
    {
        return Attribute::get(fn () => $this->ends_at?->format('G:i') ?? self::DEFAULT_END_TIME);
    }

    protected function locationLabel(): Attribute
    {
        return Attribute::get(fn () => $this->location_name ?: app(SiteSettings::class)->locationName());
    }

    protected function addressLabel(): Attribute
    {
        return Attribute::get(fn () => $this->location_address ?: app(SiteSettings::class)->locationAddress());
    }

    protected function formattedDate(): Attribute
    {
        return Attribute::get(fn () => $this->starts_at->locale('nl')->translatedFormat('j F Y'));
    }

    protected function formattedTime(): Attribute
    {
        return Attribute::get(fn () => $this->starts_at->format('H:i'));
    }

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
