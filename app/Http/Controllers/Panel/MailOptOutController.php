<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\MailOptOutRequest;
use App\Models\MailOptOut;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The addresses that get no mailings. */
class MailOptOutController extends Controller
{
    private const PER_PAGE = 25;

    public function index(Request $request): View
    {
        // Anything but a string (?search[]=x) means no search.
        $input = $request->query('search');
        $search = is_string($input) ? mb_strtolower(trim(mb_substr($input, 0, 100))) : '';
        $query = MailOptOut::query();

        if ($search !== '') {
            // "!" as escape character works the same on sqlsrv, mysql and sqlite.
            $pattern = '%'.str_replace(['!', '%', '_', '['], ['!!', '!%', '!_', '!['], $search).'%';
            $query->whereRaw("email LIKE ? ESCAPE '!'", [$pattern]);
        }

        return view('panel.opt-outs.index', [
            'optOuts' => $query->orderBy('email')->paginate(self::PER_PAGE),
            'total' => MailOptOut::query()->count(),
            'search' => $search,
        ]);
    }

    public function store(MailOptOutRequest $request): RedirectResponse
    {
        $optOut = MailOptOut::add($request->validated('email'));

        return to_route('panel.opt-outs.index')->with('success', $optOut->wasRecentlyCreated
            ? "{$optOut->email} krijgt geen mailings meer."
            : "{$optOut->email} stond al op de lijst.");
    }

    public function destroy(MailOptOut $optOut): RedirectResponse
    {
        $optOut->delete();

        return to_route('panel.opt-outs.index')->with('success', "{$optOut->email} is van de lijst gehaald.");
    }
}
