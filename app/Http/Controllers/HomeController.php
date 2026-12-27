<?php

namespace App\Http\Controllers;

use App\Enums\BlockPage;
use App\Services\CurrentEdition;
use App\Services\EventPage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function __invoke(Request $request, EventPage $page, CurrentEdition $editions): View|RedirectResponse
    {
        // "/index.php" reaches this route with the script name as base url.
        if (str_ends_with($request->getBaseUrl(), '/index.php')) {
            $directory = substr($request->getBaseUrl(), 0, -strlen('index.php'));

            return redirect()->away($request->getSchemeAndHttpHost().$directory, 301);
        }

        return $page->view(BlockPage::Home, $editions->active());
    }
}
