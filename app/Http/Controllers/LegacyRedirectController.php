<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LegacyRedirectController extends Controller
{
    public function __invoke(Request $request, string $to): RedirectResponse
    {
        $query = (string) $request->server('QUERY_STRING');

        return redirect()->to(route($to).($query === '' ? '' : '?'.$query), 301);
    }
}
