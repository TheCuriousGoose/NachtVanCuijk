<?php

namespace App\Http\Controllers\Panel\System;

use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Services\Editions\CurrentEdition;
use App\Services\Participants\SignupFigures;
use App\Services\System\Attention;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The dashboard of the edition the organiser works in. */
class DashboardController extends Controller
{
    private const LATEST_SIGNUPS = 5;

    public function __invoke(Request $request, CurrentEdition $editions, SignupFigures $figures, Attention $attention): View
    {
        $edition = $editions->forPanel();
        $data = ['username' => $request->user()->username, 'edition' => $edition];

        if ($edition === null) {
            return view('panel.system.dashboard', $data + ['attention' => [
                ['text' => 'Er is nog geen editie.', 'url' => route('panel.events.create'), 'link' => 'Editie aanmaken'],
                ...$attention->general(),
            ]]);
        }

        $totals = $figures->totals($edition);
        $classrooms = Classroom::query()->withOccupancy($edition)->orderBy('number')->get();

        return view('panel.system.dashboard', $data + [
            'totals' => $totals,
            'comparison' => $figures->comparison($edition, $totals['total']),
            'classrooms' => $classrooms,
            'days' => $figures->perDay($edition),
            'games' => $figures->entriesPerGame($edition),
            'latest' => $edition->signups()->with('classroom')->latest()->latest('id')->limit(self::LATEST_SIGNUPS)->get(),
            'attention' => [...$attention->edition($edition, $classrooms, $totals['mail_failed']), ...$attention->general()],
        ]);
    }
}
