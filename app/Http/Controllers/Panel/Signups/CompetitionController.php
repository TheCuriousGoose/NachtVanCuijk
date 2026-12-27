<?php

namespace App\Http\Controllers\Panel\Signups;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Signups\CompetitionFilterRequest;
use App\Http\Requests\Panel\Signups\StoreCompetitionEntryRequest;
use App\Models\CompetitionGame;
use App\Models\Event;
use App\Models\Signup;
use App\Services\Events\CurrentEventService;
use App\Services\Signups\CompetitionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CompetitionController extends Controller
{
    public function __construct(private CompetitionService $competitions) {}

    public function index(CompetitionFilterRequest $request, CurrentEventService $currentEvent): View
    {
        $filters = $request->validated();
        $event = isset($filters['event']) ? Event::find((int) $filters['event']) : $currentEvent->forPanel();
        $games = $this->competitions->games($event);
        $game = $games->find((int) ($filters['game'] ?? 0)) ?? $games->first();

        return view('panel.signups.competition-entries', [
            'event' => $event,
            'otherEvent' => $event && ! $event->is($currentEvent->forPanel()) ? $event : null,
            'games' => $games,
            'game' => $game,
            'players' => $game ? $this->competitions->players($event, $game) : null,
            'candidates' => $game ? $this->competitions->candidates($event, $game) : [],
        ]);
    }

    public function store(StoreCompetitionEntryRequest $request, CompetitionGame $game): RedirectResponse
    {
        $signup = $request->signup();
        abort_unless($this->competitions->isPlayedAt($game, $signup->event), 404);

        $this->competitions->add($signup, $game);

        return $this->toGame($signup, $game)->with('success', "{$signup->full_name} doet mee aan {$game->title}.");
    }

    public function destroy(Request $request, CompetitionGame $game, Signup $signup): RedirectResponse
    {
        $this->competitions->remove($signup, $game);

        return $this->toGame($signup, $game, $request->integer('page'))
            ->with('success', "{$signup->full_name} doet niet meer mee aan {$game->title}.");
    }

    private function toGame(Signup $signup, CompetitionGame $game, int $page = 0): RedirectResponse
    {
        return to_route('panel.competitions.index', array_filter([
            'event' => $signup->event_id,
            'game' => $game->getKey(),
            'page' => $page > 1 ? $page : null,
        ]));
    }
}
