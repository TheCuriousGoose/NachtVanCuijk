<?php

namespace App\Services\Participants;

use App\Models\Classroom;
use App\Models\Event;
use App\Models\Signup;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Writing signups, by visitors and by hand. The locks make concurrent writes wait for each other:
 * on the edition for the email address, on the classroom for its places. Both are read again inside
 * the transaction.
 */
class Signups
{
    public const DUPLICATE_EMAIL = 'Dit e-mailadres is al ingeschreven voor deze editie.';

    /** Whether the address has a signup in this edition. */
    public function emailTaken(Event $edition, string $email, ?Signup $except = null): bool
    {
        // lower() keeps sqlite in line with the case-insensitive production databases.
        return Signup::query()
            ->where('event_id', $edition->getKey())
            ->whereRaw('lower(email) = ?', [mb_strtolower($email)])
            ->when($except, fn ($query) => $query->whereKeyNot($except->getKey()))
            ->exists();
    }

    /**
     * A visitor of the website signs up.
     *
     * @param  array<string, mixed>  $data  validated input of the public form
     * @return Signup|null null when the signups are closed
     *
     * @throws ValidationException when the address is taken or the classroom is full
     */
    public function register(Event $edition, array $data, bool $wantsUpdates): ?Signup
    {
        return DB::transaction(function () use ($edition, $data, $wantsUpdates): ?Signup {
            // Closing the signups updates the same row, so the check also holds until the insert.
            if (! $this->lock($edition)?->signups_open) {
                return null;
            }

            $classroomId = null;

            // Visitors have no classroom.
            if (! (bool) $data['visitor']) {
                $classroomId = $this->claimPlace((int) $data['classroom_id'], $edition, false, 'Dit lokaal is vol. Kies een ander lokaal.');
            }

            if ($this->emailTaken($edition, $data['email'])) {
                throw ValidationException::withMessages(['email' => self::DUPLICATE_EMAIL]);
            }

            return $edition->signups()->create([
                ...$this->person($data),
                'classroom_id' => $classroomId,
                'wants_updates' => $wantsUpdates,
            ]);
        }, attempts: 3);
    }

    /**
     * Staff add a signup by hand, also when the signups are closed.
     *
     * @param  array<string, mixed>  $data  validated input of the panel form
     *
     * @throws ValidationException
     */
    public function add(Event $edition, array $data): Signup
    {
        return DB::transaction(function () use ($edition, $data): Signup {
            $this->lock($edition);
            $this->ensureEmailIsFree($edition, $data['email'], null);

            return $edition->signups()->create($this->byHand($data, $this->classroomByHand($data, $edition, null)));
        }, attempts: 3);
    }

    /**
     * @param  array<string, mixed>  $data  validated input of the panel form
     *
     * @throws ValidationException
     */
    public function change(Signup $signup, array $data): void
    {
        $edition = $signup->event;

        DB::transaction(function () use ($signup, $edition, $data): void {
            $this->lock($edition);
            $this->ensureEmailIsFree($edition, $data['email'], $signup);

            $signup->update($this->byHand($data, $this->classroomByHand($data, $edition, $signup->classroom_id)));
        }, attempts: 3);
    }

    /**
     * The classrooms for a select, with the places still free in the edition.
     *
     * @return array<int, string>
     */
    public function classroomChoices(?Event $edition): array
    {
        return Classroom::query()
            ->when($edition, fn ($query) => $query->withOccupancy($edition))
            ->orderBy('number')
            ->get()
            ->mapWithKeys(fn (Classroom $classroom) => [
                $classroom->getKey() => $edition
                    ? "{$classroom->number} - ".max(0, $classroom->capacity - $classroom->signups_count).' van '.$classroom->capacity.' plekken vrij'
                    : $classroom->number,
            ])
            ->all();
    }

    private function lock(Event $edition): ?Event
    {
        return Event::query()->whereKey($edition->getKey())->lockForUpdate()->first();
    }

    /** @throws ValidationException when the classroom is full or gone */
    private function claimPlace(int $classroomId, Event $edition, bool $mayOverfill, string $full, ?string $gone = null): int
    {
        Classroom::query()->whereKey($classroomId)->lockForUpdate()->first();

        // Counted after the lock: a count inside the locking query could be stale.
        $classroom = Classroom::query()->withOccupancy($edition)->find($classroomId);

        if ($classroom === null) {
            throw ValidationException::withMessages(['classroom_id' => $gone ?? $full]);
        }

        if ($classroom->isFull() && ! $mayOverfill) {
            throw ValidationException::withMessages(['classroom_id' => $full]);
        }

        return $classroomId;
    }

    /**
     * An unchanged classroom takes no new place, and staff may overfill one on purpose.
     *
     * @param  array<string, mixed>  $data
     */
    private function classroomByHand(array $data, Event $edition, ?int $current): ?int
    {
        if ((bool) $data['visitor']) {
            return null;
        }

        $classroomId = (int) $data['classroom_id'];

        return $classroomId === $current ? $classroomId : $this->claimPlace(
            $classroomId,
            $edition,
            (bool) ($data['override_full'] ?? false),
            'Dit lokaal is vol. Zet het vinkje "Toch plaatsen in vol lokaal" aan om toch te plaatsen.',
            'Kies een lokaal uit de lijst.',
        );
    }

    private function ensureEmailIsFree(Event $edition, string $email, ?Signup $current): void
    {
        // Imported data can hold duplicates: an unchanged address (ignoring case) is not a new duplicate.
        if ($current !== null && mb_strtolower((string) $current->email) === mb_strtolower($email)) {
            return;
        }

        if ($this->emailTaken($edition, $email, $current)) {
            throw ValidationException::withMessages(['email' => self::DUPLICATE_EMAIL]);
        }
    }

    /** @param  array<string, mixed>  $data */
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

    /** @param  array<string, mixed>  $data */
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
