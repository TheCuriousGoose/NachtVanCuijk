<?php

namespace App\Http\Controllers\Panel\Editions;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Editions\GameRequest;
use App\Models\CompetitionGame;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** The games editions can offer for the competitions. */
class GameController extends Controller
{
    public function index(): View
    {
        return view('panel.editions.games.index', [
            'games' => CompetitionGame::query()->orderBy('id')->get(),
        ]);
    }

    public function create(): View
    {
        return view('panel.editions.games.form', ['game' => new CompetitionGame]);
    }

    public function store(GameRequest $request): RedirectResponse
    {
        $game = new CompetitionGame;
        $game->saveWithImage($request->safe()->only(['title']), $request->file('image'), 'image');

        return to_route('panel.games.index')->with(
            'success',
            "{$game->title} is toegevoegd. Vink de game aan bij een editie om er inschrijvingen voor te openen.",
        );
    }

    public function edit(CompetitionGame $game): View
    {
        return view('panel.editions.games.form', ['game' => $game]);
    }

    public function update(GameRequest $request, CompetitionGame $game): RedirectResponse
    {
        $game->saveWithImage($request->safe()->only(['title']), $request->file('image'), 'image');

        return to_route('panel.games.index')->with('success', "{$game->title} is opgeslagen.");
    }

    public function destroy(CompetitionGame $game): RedirectResponse
    {
        // The pivot tables cascade, so deleting would silently take entries and edition choices with it.
        $reasons = DB::transaction(function () use ($game): array {
            $locked = CompetitionGame::query()->lockForUpdate()->findOrFail($game->getKey());

            $reasons = array_keys(array_filter([
                'er inschrijvingen voor zijn' => $locked->signups()->exists(),
                'de game bij een editie is aangevinkt' => $locked->events()->exists(),
            ]));

            if ($reasons === []) {
                $locked->deleteWithImage();
            }

            return $reasons;
        });

        if ($reasons !== []) {
            return to_route('panel.games.index')->with(
                'error',
                "{$game->title} kan niet worden verwijderd, omdat ".implode(' en ', $reasons).'.',
            );
        }

        return to_route('panel.games.index')->with('success', "{$game->title} is verwijderd.");
    }
}
