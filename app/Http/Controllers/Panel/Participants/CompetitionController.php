<?php

namespace App\Http\Controllers\Panel\Participants;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Participants\CompetitionFilterRequest;
use App\Models\CompetitionGame;
use App\Models\Event;
use App\Models\Signup;
use App\Services\Editions\CurrentEdition;
use Illuminate\View\View;

class CompetitionController extends Controller
{
    public function index(CompetitionFilterRequest $request, CurrentEdition $editions): View
    {
        $filters = $request->validated();
        $edition = isset($filters['event']) ? Event::find((int) $filters['event']) : $editions->forPanel();

        return view('panel.participants.competitions.index', [
            'edition' => $edition,
            'editions' => $editions->options(),
            'games' => $edition
                ? CompetitionGame::query()->ofEdition($edition)->orderBy('id')->get(['id', 'title'])
                : collect(),
            'entries' => Signup::query()
                ->where('event_id', $edition?->getKey())
                ->whereHas('competitionGames')
                ->with(['classroom', 'competitionGames:id'])
                ->orderBy('id')
                ->get(),
        ]);
    }
}
