<?php

namespace App\Http\Controllers\Panel\Events;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Events\ClassroomRequest;
use App\Models\Classroom;
use App\Services\Events\CurrentEventService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ClassroomController extends Controller
{
    public function index(CurrentEventService $currentEvent): View
    {
        $event = $currentEvent->forPanel();

        return view('panel.events.classrooms.index', [
            'event' => $event,
            'classrooms' => Classroom::query()
                ->when($event, fn (Builder $query) => $query->withOccupancy($event))
                ->withCount('signups as total_signups_count')
                ->orderBy('number')
                ->get(),
        ]);
    }

    public function create(): View
    {
        return view('panel.events.classrooms.form', ['classroom' => new Classroom]);
    }

    public function store(ClassroomRequest $request): RedirectResponse
    {
        $classroom = $this->save(new Classroom, $request->validated());

        return to_route('panel.classrooms.index')->with('success', "Klaslokaal {$classroom->number} is toegevoegd.");
    }

    public function edit(Classroom $classroom): View
    {
        return view('panel.events.classrooms.form', ['classroom' => $classroom]);
    }

    public function update(ClassroomRequest $request, CurrentEventService $currentEvent, Classroom $classroom): RedirectResponse
    {
        $this->save($classroom, $request->validated());

        $redirect = to_route('panel.classrooms.index')->with('success', "Klaslokaal {$classroom->number} is opgeslagen.");

        $event = $currentEvent->forPanel();
        $occupancy = $event ? $classroom->signups()->where('event_id', $event->getKey())->count() : 0;

        if ($occupancy > $classroom->capacity) {
            $redirect->with(
                'warning',
                "Let op: in klaslokaal {$classroom->number} zijn voor {$event->select_label} al {$occupancy} plaatsen bezet, meer dan de capaciteit van {$classroom->capacity}.",
            );
        }

        return $redirect;
    }

    public function destroy(Classroom $classroom): RedirectResponse
    {
        $deleted = DB::transaction(function () use ($classroom): bool {
            // Signup locks this row too; the foreign key would not stop a delete, it empties classroom_id.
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
     * @throws ValidationException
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
