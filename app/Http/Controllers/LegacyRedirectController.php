<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Addresses of earlier versions of the site move permanently, with their query string. */
class LegacyRedirectController extends Controller
{
    /** @param  string  $to  the name of the route that took over, set on the old route */
    public function __invoke(Request $request, string $to): RedirectResponse
    {
        $query = (string) $request->server('QUERY_STRING');

        return redirect()->to(route($to).($query === '' ? '' : '?'.$query), 301);
    }
}
