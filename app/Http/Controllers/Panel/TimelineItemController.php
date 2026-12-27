<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\TimelineItemRequest;
use App\Models\TimelineItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** The moments on the timeline of the about page. */
class TimelineItemController extends Controller
{
    public function index(): View
    {
        return view('panel.timeline.index', [
            // Oldest first, as on the about page.
            'timelineItems' => TimelineItem::query()->orderBy('happened_on')->orderBy('id')->get(),
        ]);
    }

    public function create(): View
    {
        return view('panel.timeline.form', ['item' => new TimelineItem]);
    }

    public function store(TimelineItemRequest $request): RedirectResponse
    {
        $item = new TimelineItem;
        $item->saveWithImage($request->itemAttributes(), $request->file('image'), 'image');

        return to_route('panel.timeline.index')->with('success', "{$item->title} is toegevoegd.");
    }

    public function edit(TimelineItem $timelineItem): View
    {
        return view('panel.timeline.form', ['item' => $timelineItem]);
    }

    public function update(TimelineItemRequest $request, TimelineItem $timelineItem): RedirectResponse
    {
        $timelineItem->saveWithImage($request->itemAttributes(), $request->file('image'), 'image');

        return to_route('panel.timeline.index')->with('success', "{$timelineItem->title} is opgeslagen.");
    }

    public function destroy(TimelineItem $timelineItem): RedirectResponse
    {
        $timelineItem->deleteWithImage();

        return to_route('panel.timeline.index')->with('success', "{$timelineItem->title} is verwijderd.");
    }
}
