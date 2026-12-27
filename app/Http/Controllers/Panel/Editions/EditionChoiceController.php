<?php

namespace App\Http\Controllers\Panel\Editions;

use App\Enums\BlockPage;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\Editions\CurrentEdition;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** The switcher at the top of the panel menu: the edition the organiser works in. */
class EditionChoiceController extends Controller
{
    public function __invoke(Request $request, CurrentEdition $editions): RedirectResponse
    {
        $data = $request->validate([
            'edition' => ['required', 'integer', 'exists:events,id'],
            // The screen the switcher was used on.
            'from' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', Rule::enum(BlockPage::class)],
        ]);

        $event = Event::query()->findOrFail($data['edition']);
        $editions->choose($event);

        // A screen with an edition in its url or filters would keep showing the old one.
        return match (true) {
            Str::is(['panel.pages.*', 'panel.blocks.*'], $data['from'] ?? '') => to_route('panel.pages.index', [$event, $data['page'] ?? BlockPage::Home->value]),
            Str::is('panel.signups.*', $data['from'] ?? '') => to_route('panel.signups.index'),
            Str::is('panel.competitions.*', $data['from'] ?? '') => to_route('panel.competitions.index'),
            default => back(),
        };
    }
}
