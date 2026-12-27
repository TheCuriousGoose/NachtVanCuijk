<?php

namespace App\Http\Controllers\Panel\Editions;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Editions\ClassroomRequest;
use App\Models\Classroom;
use App\Services\Editions\CurrentEdition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Classrooms are shared by all editions. */
class ClassroomController extends Controller
{
    public function index(CurrentEdition $editions): View
    {
        $edition = $editions->forPanel();

        return view('panel.editions.classrooms.index', [
            'edition' => $edition,
            'classrooms' => Classroom::query()
                ->when($edition, fn (Builder $query) => $query->withOccupancy($edition))
                // Over all editions: decides whether a classroom can be deleted.
                ->withCount('signups as total_signups_count')
                ->orderBy('number')
                ->get(),
        ]);
    }

    public function create(): View
    {
        return view('panel.editions.classrooms.form', ['classroom' => new Classroom]);
    }

    public function store(ClassroomRequest $request): RedirectResponse
    {
        $classroom = $this->save(new Classroom, $request->validated());

        return to_route('panel.classrooms.index')->with('success', "Klaslokaal {$classroom->number} is toegevoegd.");
    }

    public function edit(Classroom $classroom): View
    {
        return view('panel.editions.classrooms.form', ['classroom' => $classroom]);
    }

    public function update(ClassroomRequest $request, CurrentEdition $editions, Classroom $classroom): RedirectResponse
    {
        $this->save($classroom, $request->validated());

        $redirect = to_route('panel.classrooms.index')->with('success', "Klaslokaal {$classroom->number} is opgeslagen.");

        $edition = $editions->forPanel();
        $occupancy = $edition ? $classroom->signups()->where('event_id', $edition->getKey())->count() : 0;

        if ($occupancy > $classroom->capacity) {
            $redirect->with(
                'warning',
                "Let op: in klaslokaal {$classroom->number} zijn voor {$edition->select_label} al {$occupancy} plaatsen bezet, meer dan de capaciteit van {$classroom->capacity}.",
            );
        }

        return $redirect;
    }

    public function destroy(Classroom $classroom): RedirectResponse
    {
        $deleted = DB::transaction(function () use ($classroom): bool {
            // The public signup locks the same row, so no signup can arrive between the check and the delete.
            // The foreign key would not stop it: it empties classroom_id instead.
            $locked = Classroom::query()->lockForUpdate()->findOrFail($classroom->getKey());

            if ($locked->signups()->exists()) {
                return false;
            }

            return (bool) $locked->delete();
        });

        return to_route('panel.classrooms.index')->with(
            $deleted ? 'success' : 'error',
            $deleted
                ? "Klaslokaal {$classroom->number} is verwijderd."
                : "Klaslokaal {$classroom->number} heeft inschrijvingen en kan daarom niet worden verwijderd.",
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws ValidationException when another request took the number after it was validated
     */
    private function save(Classroom $classroom, array $attributes): Classroom
    {
        try {
            $classroom->fill($attributes)->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['number' => ClassroomRequest::NUMBER_TAKEN]);
        }

        return $classroom;
    }
}
