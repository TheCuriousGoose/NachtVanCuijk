<?php

namespace App\Http\Controllers;

use App\Enums\BlockPage;
use App\Models\Event;
use App\Services\EventPage;
use Illuminate\Contracts\View\View;

class CharityController extends Controller
{
    public function __invoke(EventPage $page): View
    {
        return $page->view(BlockPage::Charity, Event::current());
    }
}
