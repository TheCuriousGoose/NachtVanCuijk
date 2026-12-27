<?php

namespace App\Models;

use Database\Factories\HotLapFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

#[Fillable(['event_id', 'name', 'lap_time_ms'])]
class HotLap extends Model
{
    /** @use HasFactory<HotLapFactory> */
    use HasFactory;

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * Parses "m:ss.mmm" or "m:ss:mmm" to milliseconds. The fraction is padded on the right,
     * so "1:16.33" is 76330.
     *
     * @throws InvalidArgumentException
     */
    public static function parse(string $time): int
    {
        if (! preg_match('/^(\d{1,2}):([0-5]\d)[.:](\d{1,3})$/D', trim($time), $parts)) {
            throw new InvalidArgumentException("Invalid lap time [{$time}], expected m:ss.mmm.");
        }

        return ((int) $parts[1] * 60 + (int) $parts[2]) * 1000 + (int) str_pad($parts[3], 3, '0');
    }

    /** For example "1:16.330". */
    protected function formattedTime(): Attribute
    {
        return Attribute::get(fn () => sprintf(
            '%d:%02d.%03d',
            intdiv($this->lap_time_ms, 60000),
            intdiv($this->lap_time_ms, 1000) % 60,
            $this->lap_time_ms % 1000,
        ));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'event_id' => 'integer',
            'lap_time_ms' => 'integer',
        ];
    }
}
