<?php

namespace App\Http\Controllers\Panel\Content;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Content\SponsorRequest;
use App\Models\Sponsor;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SponsorController extends Controller
{
    public function index(): View
    {
        return view('panel.content.sponsors.index', [
            'sponsors' => Sponsor::query()->orderBy('id')->get(),
        ]);
    }

    public function create(): View
    {
        return view('panel.content.sponsors.form', ['sponsor' => new Sponsor]);
    }

    public function store(SponsorRequest $request): RedirectResponse
    {
        $sponsor = new Sponsor;
        $sponsor->saveWithImage($request->safe()->only(['name', 'website_url']), $request->file('logo'), 'logo');

        return to_route('panel.sponsors.index')->with('success', "{$sponsor->name} is toegevoegd.");
    }

    public function edit(Sponsor $sponsor): View
    {
        return view('panel.content.sponsors.form', ['sponsor' => $sponsor]);
    }

    public function update(SponsorRequest $request, Sponsor $sponsor): RedirectResponse
    {
        $sponsor->saveWithImage($request->safe()->only(['name', 'website_url']), $request->file('logo'), 'logo');

        return to_route('panel.sponsors.index')->with('success', "{$sponsor->name} is opgeslagen.");
    }

    public function destroy(Sponsor $sponsor): RedirectResponse
    {
        $sponsor->deleteWithImage();

        return to_route('panel.sponsors.index')->with('success', "{$sponsor->name} is verwijderd.");
    }
}
