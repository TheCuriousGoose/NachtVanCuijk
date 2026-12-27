<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Requests\Public\StoreCompetitionSignupRequest;
use App\Models\CompetitionGame;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class CompetitionSignupController extends Controller
{
    public function store(StoreCompetitionSignupRequest $request): RedirectResponse
    {
        $signup = $request->signup();
        $games = $request->validated('games');

        // The lock stops a double submit from inserting the same game twice.
        DB::transaction(function () use ($signup, $games): void {
            $signup->newQuery()->whereKey($signup->getKey())->lockForUpdate()->first();
            $signup->competitionGames()->syncWithoutDetaching($games);
        }, attempts: 3);

        // Only what was chosen now: whoever knows an address must not learn what it chose before.
        $titles = CompetitionGame::query()->whereKey($games)->orderBy('id')->pluck('title')->all();

        return to_route('competitions.create')->with('success', 'Je hebt je aangemeld voor '.Arr::join($titles, ', ', ' en ').'!');
    }
}
