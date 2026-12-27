<?php

namespace App\Http\Controllers\Panel\Content;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Content\TimelineRequest;
use App\Models\TimelineItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class TimelineController extends Controller
{
    public function index(): View
    {
        return view('panel.content.timeline.index', [
            'timelineItems' => TimelineItem::query()->orderBy('happened_on')->orderBy('id')->get(),
        ]);
    }

    public function create(): View
    {
        return view('panel.content.timeline.form', ['item' => new TimelineItem]);
    }

    public function store(TimelineRequest $request): RedirectResponse
    {
        $item = new TimelineItem;
        $item->saveWithImage($request->itemAttributes(), $request->file('image'), 'image');

        return to_route('panel.timeline.index')->with('success', "{$item->title} is toegevoegd.");
    }

    public function edit(TimelineItem $timelineItem): View
    {
        return view('panel.content.timeline.form', ['item' => $timelineItem]);
    }

    public function update(TimelineRequest $request, TimelineItem $timelineItem): RedirectResponse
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
