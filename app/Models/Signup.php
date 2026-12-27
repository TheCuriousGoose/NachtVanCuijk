<?php

namespace App\Models;

use App\Mail\SignupConfirmation;
use Database\Factories\SignupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

#[Fillable([
    'event_id', 'classroom_id', 'first_name', 'last_name', 'student_number', 'email',
    'is_visitor', 'wants_snack_car', 'is_present', 'has_paid_snack_car', 'wants_updates',
])]
class Signup extends Model
{
    /** @use HasFactory<SignupFactory> */
    use HasFactory;

    protected $attributes = [
        'is_visitor' => false,
        'wants_snack_car' => false,
        'is_present' => false,
        'has_paid_snack_car' => false,
        'wants_updates' => false,
    ];

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<Classroom, $this> */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    /** @return BelongsToMany<CompetitionGame, $this> */
    public function competitionGames(): BelongsToMany
    {
        return $this->belongsToMany(CompetitionGame::class)->withTimestamps();
    }

    /**
     * Never throws.
     *
     * @return bool whether the mail server accepted it
     */
    public function sendConfirmation(): bool
    {
        try {
            Mail::to([['email' => $this->email, 'name' => $this->full_name]])->send(new SignupConfirmation($this));
        } catch (Throwable $exception) {
            // Mail server messages quote the address, so only the type is logged.
            Log::error('Signup confirmation mail failed.', [
                'signup_id' => $this->getKey(),
                'exception' => $exception::class,
                'code' => $exception->getCode(),
            ]);
            $this->forceFill(['confirmation_failed_at' => now()])->save();

            return false;
        }

        $this->forceFill(['confirmation_sent_at' => now(), 'confirmation_failed_at' => null])->save();

        return true;
    }

    protected function fullName(): Attribute
    {
        return Attribute::get(fn () => trim("{$this->first_name} {$this->last_name}"));
    }

    /**
     * @param  Builder<Signup>  $query
     * @param  array<string, mixed>  $filters
     */
    #[Scope]
    protected function matching(Builder $query, array $filters): void
    {
        $flags = [
            'visitor' => 'is_visitor',
            'present' => 'is_present',
            'snack_car' => 'wants_snack_car',
            'snack_car_paid' => 'has_paid_snack_car',
        ];

        foreach ($flags as $filter => $column) {
            if (isset($filters[$filter])) {
                $query->where($column, (int) $filters[$filter]);
            }
        }

        match ($filters['confirmation'] ?? null) {
            'failed' => $query->whereNotNull('confirmation_failed_at'),
            'sent' => $query->whereNotNull('confirmation_sent_at')->whereNull('confirmation_failed_at'),
            'none' => $query->whereNull('confirmation_sent_at')->whereNull('confirmation_failed_at'),
            default => null,
        };

        if (isset($filters['classroom_id'])) {
            $query->where('classroom_id', (int) $filters['classroom_id']);
        }

        $words = preg_split('/\s+/u', trim((string) ($filters['search'] ?? '')), 8, PREG_SPLIT_NO_EMPTY) ?: [];

        foreach ($words as $word) {
            // "!" as escape character works on sqlsrv, mysql and sqlite.
            $pattern = '%'.str_replace(['!', '%', '_', '['], ['!!', '!%', '!_', '!['], $word).'%';

            $query->where(function (Builder $match) use ($pattern): void {
                foreach (['first_name', 'last_name', 'email', 'student_number'] as $column) {
                    $match->orWhereRaw("{$column} LIKE ? ESCAPE '!'", [$pattern]);
                }
            });
        }
    }

    /** @param  Builder<Signup>  $query */
    #[Scope]
    protected function byName(Builder $query): void
    {
        $query->orderByRaw('lower(first_name), lower(last_name)')->orderBy('id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'event_id' => 'integer',
            'classroom_id' => 'integer',
            'is_visitor' => 'boolean',
            'wants_snack_car' => 'boolean',
            'is_present' => 'boolean',
            'has_paid_snack_car' => 'boolean',
            'wants_updates' => 'boolean',
            'confirmation_sent_at' => 'datetime',
            'confirmation_failed_at' => 'datetime',
        ];
    }
}
