<?php

namespace App\Http\Controllers\Panel\Participants;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Participants\CompetitionFilterRequest;
use App\Models\CompetitionGame;
use App\Models\Event;
use App\Models\Signup;
use App\Services\Editions\CurrentEdition;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class CompetitionController extends Controller
{
    public function index(CompetitionFilterRequest $request, CurrentEdition $editions): View
    {
        $filters = $request->validated();
        $edition = isset($filters['event']) ? Event::find((int) $filters['event']) : $editions->forPanel();

        return view('panel.participants.competitions.index', [
            'edition' => $edition,
            'editions' => Event::query()->latestFirst()->get()->pluck('select_label', 'id'),
            'games' => $this->games($edition),
            'entries' => Signup::query()
                ->where('event_id', $edition?->getKey())
                ->whereHas('competitionGames')
                ->with(['classroom', 'competitionGames:id'])
                ->orderBy('id')
                ->get(),
        ]);
    }

    /** The games of the edition, plus games that have entries in it even when the edition no longer offers them. */
    private function games(?Event $edition): Collection
    {
        if ($edition === null) {
            return collect();
        }

        $offered = $edition->competitionGames()
            ->orderBy('competition_games.id')
            ->get(['competition_games.id', 'competition_games.title']);

        $withEntries = CompetitionGame::query()
            ->whereHas('signups', fn ($signups) => $signups->where('signups.event_id', $edition->getKey()))
            ->get(['id', 'title']);

        return $offered->merge($withEntries)->unique('id')->sortBy('id')->values();
    }
}
