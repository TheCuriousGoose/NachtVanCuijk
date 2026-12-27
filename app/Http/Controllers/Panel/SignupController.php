<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\SignupFilterRequest;
use App\Http\Requests\Panel\SignupRequest;
use App\Http\Requests\Panel\UpdateSignupRequest;
use App\Models\Classroom;
use App\Models\Event;
use App\Models\MailOptOut;
use App\Models\Signup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SignupController extends Controller
{
    private const PER_PAGE = 25;

    /** Escape character for LIKE. "!" works the same on sqlsrv, mysql and sqlite with an explicit ESCAPE clause. */
    private const LIKE_ESCAPE = '!';

    public function index(SignupFilterRequest $request): View
    {
        $filters = $request->validated();
        $edition = $this->edition(isset($filters['event']) ? (int) $filters['event'] : null);

        // A missing edition gives where event_id IS NULL, which matches nothing.
        $query = Signup::query()
            ->where('event_id', $edition?->getKey())
            ->with('classroom');

        $this->applyFilters($query, $filters);

        $signups = $query->orderBy('id')->paginate(self::PER_PAGE)->withQueryString();

        return view('panel.signups.index', [
            'signups' => $signups,
            'edition' => $edition,
            'editions' => $this->editions(),
            'classrooms' => Classroom::query()->orderBy('number')->get(),
            // The list state that the add, edit and delete pages return to.
            'back' => array_filter($filters + ['event' => $edition?->getKey()], fn ($value) => $value !== null && $value !== ''),
        ]);
    }

    public function create(Request $request): View
    {
        $edition = SignupFilterRequest::editionOf($request);

        return view('panel.signups.form', [
            'signup' => new Signup,
            'edition' => $edition,
            'classrooms' => $this->classrooms($edition),
            'back' => $this->back($request, $edition),
        ]);
    }

    public function store(SignupRequest $request): RedirectResponse
    {
        $edition = $request->edition();

        if ($edition === null) {
            return to_route('panel.signups.index')->with('error', 'Er is geen editie om een aanmelding aan toe te voegen.');
        }

        $data = $request->validated();

        $signup = DB::transaction(function () use ($data, $edition): Signup {
            // Same locks as the public signup: the edition serialises the email check, the classroom the places.
            Event::query()->whereKey($edition->getKey())->lockForUpdate()->first();
            $this->ensureEmailIsFree($edition, $data['email'], null);

            return $edition->signups()->create($this->attributes($data, $this->classroomFor($data, $edition, null)));
        }, attempts: 3);

        return to_route('panel.signups.index', SignupFilterRequest::listFilters($request))
            ->with('success', "Aanmelding van {$signup->full_name} is toegevoegd.");
    }

    public function edit(Request $request, Signup $signup): View
    {
        return view('panel.signups.form', [
            'signup' => $signup,
            'edition' => $signup->event,
            'optedOut' => MailOptOut::covers($signup->email),
            'classrooms' => $this->classrooms($signup->event),
            'back' => $this->back($request, $signup->event),
        ]);
    }

    public function save(SignupRequest $request, Signup $signup): RedirectResponse
    {
        $edition = $signup->event;
        $data = $request->validated();

        DB::transaction(function () use ($data, $edition, $signup): void {
            Event::query()->whereKey($edition->getKey())->lockForUpdate()->first();
            $this->ensureEmailIsFree($edition, $data['email'], $signup);

            $signup->update($this->attributes($data, $this->classroomFor($data, $edition, $signup->classroom_id)));
        }, attempts: 3);

        return to_route('panel.signups.index', SignupFilterRequest::listFilters($request))
            ->with('success', "Aanmelding van {$signup->full_name} is opgeslagen.");
    }

    /** The competition entries go with the signup (foreign key cascade). */
    public function destroy(Request $request, Signup $signup): RedirectResponse
    {
        $name = $signup->full_name;
        $signup->delete();

        return to_route('panel.signups.index', SignupFilterRequest::listFilters($request))
            ->with('success', "Aanmelding van {$name} is verwijderd.");
    }

    public function update(UpdateSignupRequest $request, Signup $signup): JsonResponse
    {
        $signup->update($request->validated());

        return response()->json([
            'id' => $signup->id,
            'is_present' => $signup->is_present,
            'has_paid_snack_car' => $signup->has_paid_snack_car,
        ]);
    }

    /** @param  Builder<Signup>  $query  @param  array<string, mixed>  $filters */
    private function applyFilters(Builder $query, array $filters): void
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

        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $pattern = '%'.$this->escapeLike($search).'%';
            $escape = self::LIKE_ESCAPE;

            $query->where(function (Builder $match) use ($pattern, $escape): void {
                $match->whereRaw("first_name LIKE ? ESCAPE '{$escape}'", [$pattern])
                    ->orWhereRaw("last_name LIKE ? ESCAPE '{$escape}'", [$pattern])
                    ->orWhereRaw("email LIKE ? ESCAPE '{$escape}'", [$pattern]);
            });
        }
    }

    private function escapeLike(string $value): string
    {
        return str_replace(
            [self::LIKE_ESCAPE, '%', '_', '['],
            [self::LIKE_ESCAPE.self::LIKE_ESCAPE, self::LIKE_ESCAPE.'%', self::LIKE_ESCAPE.'_', self::LIKE_ESCAPE.'['],
            $value,
        );
    }

    /** The chosen edition, else the active one, else the latest one. */
    private function edition(?int $id): ?Event
    {
        if ($id !== null) {
            return Event::find($id);
        }

        return Event::currentOrLatest();
    }

    /** @return Collection<int, string> */
    private function editions(): Collection
    {
        return Event::query()
            ->latestFirst()
            ->get()
            ->mapWithKeys(fn (Event $event) => [$event->getKey() => $event->select_label]);
    }

    /** Classrooms with the places still free in the edition, for the select. */
    private function classrooms(?Event $edition): Collection
    {
        return Classroom::query()
            ->when($edition, fn (Builder $query) => $query->withOccupancy($edition))
            ->orderBy('number')
            ->get()
            ->mapWithKeys(fn (Classroom $classroom) => [
                $classroom->getKey() => $edition
                    ? "{$classroom->number} - ".max(0, $classroom->capacity - $classroom->signups_count).' van '.$classroom->capacity.' plekken vrij'
                    : $classroom->number,
            ]);
    }

    /** The list state a form sends back, including the edition the new signup goes to. */
    private function back(Request $request, ?Event $edition): array
    {
        return array_filter(
            SignupFilterRequest::listFilters($request) + ['event' => $edition?->getKey()],
            fn ($value) => $value !== null && $value !== '',
        );
    }

    /** @throws ValidationException when the address already has a signup in this edition */
    private function ensureEmailIsFree(Event $edition, string $email, ?Signup $current): void
    {
        // Imported data can hold duplicates: an unchanged address (ignoring case) is not a new duplicate.
        if ($current !== null && mb_strtolower((string) $current->email) === mb_strtolower($email)) {
            return;
        }

        $taken = Signup::query()
            ->where('event_id', $edition->getKey())
            ->whereRaw('lower(email) = ?', [mb_strtolower($email)])
            ->when($current, fn (Builder $query) => $query->whereKeyNot($current->getKey()))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['email' => SignupRequest::DUPLICATE_EMAIL]);
        }
    }

    /**
     * Visitors have no classroom. A participant takes a place: a full classroom is refused unless
     * staff ticked the override. An unchanged classroom takes no new place.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    private function classroomFor(array $data, Event $edition, ?int $current): ?int
    {
        if ((bool) $data['visitor']) {
            return null;
        }

        $classroomId = (int) $data['classroom_id'];

        if ($classroomId === $current) {
            return $classroomId;
        }

        // Same lock as the public signup, then the count after the lock.
        Classroom::query()->whereKey($classroomId)->lockForUpdate()->first();
        $classroom = Classroom::query()->withOccupancy($edition)->find($classroomId);

        if ($classroom === null) {
            throw ValidationException::withMessages(['classroom_id' => 'Kies een lokaal uit de lijst.']);
        }

        if ($classroom->isFull() && ! (bool) ($data['override_full'] ?? false)) {
            throw ValidationException::withMessages([
                'classroom_id' => 'Dit lokaal is vol. Zet het vinkje "Toch plaatsen in vol lokaal" aan om toch te plaatsen.',
            ]);
        }

        return $classroomId;
    }

    /** @param  array<string, mixed>  $data */
    private function attributes(array $data, ?int $classroomId): array
    {
        return [
            'classroom_id' => $classroomId,
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'student_number' => $data['student_number'],
            'email' => $data['email'],
            'is_visitor' => (bool) $data['visitor'],
            'wants_snack_car' => (bool) $data['snack_car'],
            'is_present' => (bool) ($data['is_present'] ?? false),
            'has_paid_snack_car' => (bool) ($data['has_paid_snack_car'] ?? false),
        ];
    }
}
