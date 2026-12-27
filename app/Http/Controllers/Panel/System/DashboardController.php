<?php

namespace App\Http\Controllers\Panel\System;

use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Services\Events\CurrentEventService;
use App\Services\Signups\SignupStatistics;
use App\Services\System\DashboardWarnings;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    private const LATEST_SIGNUPS = 5;

    public function __invoke(Request $request, CurrentEventService $currentEvent, SignupStatistics $figures, DashboardWarnings $warnings): View
    {
        $event = $currentEvent->forPanel();
        $data = ['username' => $request->user()->username, 'event' => $event];

        if ($event === null) {
            return view('panel.system.dashboard', $data + ['attention' => [
                ['text' => 'Er is nog geen editie.', 'url' => route('panel.events.create'), 'link' => 'Editie aanmaken'],
                ...$warnings->general(),
            ]]);
        }

        $totals = $figures->totals($event);
        $classrooms = Classroom::query()->withOccupancy($event)->orderBy('number')->get();

        return view('panel.system.dashboard', $data + [
            'totals' => $totals,
            'comparison' => $figures->comparison($event, $totals['total']),
            'classrooms' => $classrooms,
            'days' => $figures->perDay($event),
            'games' => $figures->entriesPerGame($event),
            'latest' => $event->signups()->with('classroom')->latest()->latest('id')->limit(self::LATEST_SIGNUPS)->get(),
            'attention' => [...$warnings->forEvent($event, $classrooms, $totals['mail_failed']), ...$warnings->general()],
        ]);
    }
}
