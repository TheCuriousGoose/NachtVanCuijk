<?php

namespace App\Services\Signups;

use App\Enums\MailingRecipientStatus;
use App\Models\Classroom;
use App\Models\Event;
use App\Models\MailingRecipient;
use App\Models\Signup;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SignupService
{
    public const DUPLICATE_EMAIL = 'Dit e-mailadres is al ingeschreven voor deze editie.';

    /** ".invalid" can never receive mail. */
    public const ANONYMOUS_DOMAIN = '@verwijderd.invalid';

    public function emailTaken(Event $event, string $email, ?Signup $except = null): bool
    {
        // lower() keeps sqlite case-insensitive like the production databases.
        return Signup::query()
            ->where('event_id', $event->getKey())
            ->whereRaw('lower(email) = ?', [mb_strtolower($email)])
            ->when($except, fn ($query) => $query->whereKeyNot($except->getKey()))
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function register(Event $event, array $data, bool $wantsUpdates): ?Signup
    {
        return DB::transaction(function () use ($event, $data, $wantsUpdates): ?Signup {
            // Closing or switching updates this row too, so the check holds until the insert.
            $current = $this->lock($event);

            if (! $current?->signups_open || ! $current->is_active) {
                return null;
            }

            $classroomId = null;

            if (! (bool) $data['visitor']) {
                $classroomId = $this->claimPlace((int) $data['classroom_id'], $event, false, 'Dit lokaal is vol. Kies een ander lokaal.');
            }

            if ($this->emailTaken($event, $data['email'])) {
                throw ValidationException::withMessages(['email' => self::DUPLICATE_EMAIL]);
            }

            return $event->signups()->create([
                ...$this->person($data),
                'classroom_id' => $classroomId,
                'wants_updates' => $wantsUpdates,
            ]);
        }, attempts: 3);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function add(Event $event, array $data): Signup
    {
        return DB::transaction(function () use ($event, $data): Signup {
            $this->lock($event);
            $this->ensureEmailIsFree($event, $data['email'], null);

            $signup = $event->signups()->create($this->byHand($data, $this->classroomByHand($data, $event, null)));
            $this->syncGames($signup, $data);

            return $signup;
        }, attempts: 3);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function change(Signup $signup, array $data): void
    {
        $event = $signup->event;

        DB::transaction(function () use ($signup, $event, $data): void {
            $this->lock($event);
            $this->ensureEmailIsFree($event, $data['email'], $signup);

            $signup->update($this->byHand($data, $this->classroomByHand($data, $event, $signup->classroom_id)));
            $this->syncGames($signup, $data);
        }, attempts: 3);
    }

    /** @return array<int, string> */
    public function classroomChoices(?Event $event): array
    {
        return Classroom::query()
            ->when($event, fn ($query) => $query->withOccupancy($event))
            ->orderBy('number')
            ->get()
            ->mapWithKeys(fn (Classroom $classroom) => [
                $classroom->getKey() => $event
                    ? "{$classroom->number} - ".max(0, $classroom->capacity - $classroom->signups_count).' van '.$classroom->capacity.' plekken vrij'
                    : $classroom->number,
            ])
            ->all();
    }

    /** @param array<string, mixed> $data */
    private function syncGames(Signup $signup, array $data): void
    {
        if (array_key_exists('games', $data)) {
            $signup->competitionGames()->sync($data['games'] ?? []);
        }
    }

    /** The opt-out list is left alone: it has to work when the address signs up again. */
    public function delete(Signup $signup): void
    {
        DB::transaction(function () use ($signup): void {
            $email = mb_strtolower((string) $signup->email);
            $signup->delete();

            if ($email === '' || Signup::query()->whereRaw('lower(email) = ?', [$email])->exists()) {
                return;
            }

            MailingRecipient::query()->whereRaw('lower(email) = ?', [$email])->get()->each(function (MailingRecipient $recipient): void {
                $pending = $recipient->status === MailingRecipientStatus::Pending;

                $recipient->forceFill([
                    // The rows stay for the counts, and an address is unique per mailing.
                    'email' => 'inschrijving-'.$recipient->getKey().self::ANONYMOUS_DOMAIN,
                    'first_name' => '',
                    'status' => $pending ? MailingRecipientStatus::Skipped : $recipient->status,
                    // A failure reason can quote the address.
                    'error' => $pending ? 'Inschrijving verwijderd.' : ($recipient->error === null ? null : 'Gegevens verwijderd.'),
                ])->save();
            });
        });
    }

    private function lock(Event $event): ?Event
    {
        return Event::query()->whereKey($event->getKey())->lockForUpdate()->first();
    }

    /** @throws ValidationException */
    private function claimPlace(int $classroomId, Event $event, bool $mayOverfill, string $full, ?string $gone = null): int
    {
        Classroom::query()->whereKey($classroomId)->lockForUpdate()->first();

        // Counted after the lock: a count inside the locking query could be stale.
        $classroom = Classroom::query()->withOccupancy($event)->find($classroomId);

        if ($classroom === null) {
            throw ValidationException::withMessages(['classroom_id' => $gone ?? $full]);
        }

        if ($classroom->isFull() && ! $mayOverfill) {
            throw ValidationException::withMessages(['classroom_id' => $full]);
        }

        return $classroomId;
    }

    /** @param array<string, mixed> $data */
    private function classroomByHand(array $data, Event $event, ?int $current): ?int
    {
        if ((bool) $data['visitor']) {
            return null;
        }

        $classroomId = (int) $data['classroom_id'];

        return $classroomId === $current ? $classroomId : $this->claimPlace(
            $classroomId,
            $event,
            (bool) ($data['override_full'] ?? false),
            'Dit lokaal is vol. Zet het vinkje "Toch plaatsen in vol lokaal" aan om toch te plaatsen.',
            'Kies een lokaal uit de lijst.',
        );
    }

    private function ensureEmailIsFree(Event $event, string $email, ?Signup $current): void
    {
        // Imported data holds duplicates: an unchanged address is not a new one.
        if ($current !== null && mb_strtolower((string) $current->email) === mb_strtolower($email)) {
            return;
        }

        if ($this->emailTaken($event, $email, $current)) {
            throw ValidationException::withMessages(['email' => self::DUPLICATE_EMAIL]);
        }
    }

    /** @param array<string, mixed> $data */
    private function person(array $data): array
    {
        return [
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'student_number' => $data['student_number'],
            'email' => $data['email'],
            'is_visitor' => (bool) $data['visitor'],
            'wants_snack_car' => (bool) $data['snack_car'],
        ];
    }

    /** @param array<string, mixed> $data */
    private function byHand(array $data, ?int $classroomId): array
    {
        return [
            ...$this->person($data),
            'classroom_id' => $classroomId,
            'is_present' => (bool) ($data['is_present'] ?? false),
            'has_paid_snack_car' => (bool) ($data['has_paid_snack_car'] ?? false),
        ];
    }
}
