<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCompetitionSignupRequest;
use App\Models\Event;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class CompetitionSignupController extends Controller
{
    public function create(): View
    {
        $event = Event::current();

        return view('pages.competitions', [
            'event' => $event,
            'games' => $event
                ? $event->competitionGames()->orderBy('competition_games.id')->get()
                : collect(),
        ]);
    }

    public function store(StoreCompetitionSignupRequest $request): RedirectResponse
    {
        $signup = $request->signup();

        // The lock stops a double submit from inserting the same game twice.
        DB::transaction(function () use ($signup, $request): void {
            $signup->newQuery()->whereKey($signup->getKey())->lockForUpdate()->first();
            $signup->competitionGames()->syncWithoutDetaching($request->validated('games'));
        }, attempts: 3);

        return to_route('competitions.create')->with('success', 'Je hebt je aangemeld voor de competitie!');
    }
}
