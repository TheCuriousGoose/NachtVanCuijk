<?php

namespace App\Http\Controllers;

use App\Enums\BlockPage;
use App\Services\CurrentEdition;
use App\Services\EventPage;
use Illuminate\Contracts\View\View;

class TermsController extends Controller
{
    public function __invoke(EventPage $page, CurrentEdition $editions): View
    {
        return $page->view(BlockPage::Terms, $editions->active());
    }
}
