<?php

namespace App\Models;

use Database\Factories\MailOptOutFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

#[Fillable(['email'])]
class MailOptOut extends Model
{
    /** @use HasFactory<MailOptOutFactory> */
    use HasFactory;

    public static function add(string $email): self
    {
        $email = self::normalize($email);

        return DB::transaction(function () use ($email): self {
            Signup::query()->whereRaw('lower(email) = ?', [$email])->update(['wants_updates' => false]);

            return static::query()->firstOrCreate(['email' => $email]);
        });
    }

    public static function covers(string $email): bool
    {
        return static::query()->where('email', self::normalize($email))->exists();
    }

    private static function normalize(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    protected function email(): Attribute
    {
        return Attribute::set(fn (string $value) => self::normalize($value));
    }
}
