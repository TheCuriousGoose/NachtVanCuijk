<?php

namespace App\Http\Controllers\Panel\Content;

use App\Enums\BlockType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Content\BlockRequest;
use App\Models\Event;
use App\Models\EventBlock;
use App\Services\Content\PageBlocks;
use App\Services\Content\PageDrafts;
use App\Support\Content\FixedBlocks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Changing one block. The routes are scoped: a block of another edition is not found. */
class BlockController extends Controller
{
    public function edit(PageDrafts $drafts, Event $event, EventBlock $block): View
    {
        return view('panel.content.blocks.edit', ['event' => $event, 'block' => $block->load('items'), 'hasDraft' => $drafts->hasDraft($event, $block->page)]);
    }

    public function update(BlockRequest $request, PageBlocks $pages, Event $event, EventBlock $block): RedirectResponse
    {
        $pages->save(
            $block,
            $request->blockAttributes(),
            $request->file('image'),
            $request->boolean('remove_image'),
            $request->itemRows(),
            $request->itemMove(),
        );

        // Buttons among the items save and stay on the form.
        if (($request->validated('action') ?? 'save') !== 'save') {
            return redirect(route('panel.blocks.edit', [$event, $block]).'#onderdelen')->with('success', 'Opgeslagen.');
        }

        return $this->toPage($event, $block)->with('success', "Het blok \"{$block->type->label()}\" is opgeslagen.");
    }

    public function move(Request $request, PageBlocks $pages, Event $event, EventBlock $block): RedirectResponse
    {
        $data = $request->validate(['direction' => ['required', 'in:up,down']]);
        $pages->move($block, $data['direction'] === 'up' ? -1 : 1);

        return $this->toPage($event, $block);
    }

    public function visibility(Request $request, FixedBlocks $fixed, Event $event, EventBlock $block): RedirectResponse
    {
        $data = $request->validate(['visible' => ['required', 'boolean']]);

        if ($block->type === BlockType::Hero) {
            return $this->toPage($event, $block)->with('error', 'De openingsfoto blijft altijd zichtbaar.');
        }

        if ($fixed->isFixed($block->type) && ! $data['visible']) {
            return $this->toPage($event, $block)->with('error', 'Dit blok hoort vast bij deze pagina en blijft zichtbaar.');
        }

        $block->update(['is_visible' => (bool) $data['visible']]);

        return $this->toPage($event, $block)->with('success', $block->is_visible
            ? "Het blok \"{$block->type->label()}\" is weer zichtbaar."
            : "Het blok \"{$block->type->label()}\" is verborgen.");
    }

    public function duplicate(PageBlocks $pages, Event $event, EventBlock $block): RedirectResponse
    {
        return $pages->duplicate($block) === null
            ? $this->toPage($event, $block)->with('error', 'Van dit blok kan er maar een op de pagina staan.')
            : $this->toPage($event, $block)->with('success', 'Het blok is gekopieerd; de kopie staat eronder.');
    }

    public function destroy(PageBlocks $pages, Event $event, EventBlock $block): RedirectResponse
    {
        return $pages->delete($block)
            ? $this->toPage($event, $block)->with('success', "Het blok \"{$block->type->label()}\" is verwijderd.")
            : $this->toPage($event, $block)->with('error', $block->type === BlockType::Hero
                ? 'De openingsfoto kun je aanpassen, niet verwijderen.'
                : 'Dit blok hoort vast bij deze pagina en kan niet weg.');
    }

    private function toPage(Event $event, EventBlock $block): RedirectResponse
    {
        return to_route('panel.pages.index', [$event, $block->page->value]);
    }
}
