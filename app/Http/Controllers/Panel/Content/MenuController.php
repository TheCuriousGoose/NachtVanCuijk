<?php

namespace App\Http\Controllers\Panel\Content;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Content\MenuButtonRequest;
use App\Http\Requests\Panel\Content\MenuItemRequest;
use App\Models\MenuColumn;
use App\Models\MenuItem;
use App\Services\Settings\SiteMenu;
use App\Services\Settings\SiteSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MenuController extends Controller
{
    public function __construct(private SiteMenu $menu, private SiteSettings $settings) {}

    public function index(): View
    {
        return view('panel.content.menu.index', [
            'headerItems' => $this->menu->headerItems(),
            'columns' => $this->menu->columns(),
            'button' => [
                'enabled' => $this->settings->get('header_button_enabled') === '1',
                'label' => $this->settings->get('header_button_label'),
                'link' => $this->settings->get('header_button_link'),
            ],
            'copyright' => $this->settings->get('footer_copyright'),
        ]);
    }

    public function create(Request $request): View
    {
        $column = $request->filled('column') ? MenuColumn::query()->findOrFail($request->integer('column')) : null;

        return view('panel.content.menu.item-form', ['item' => new MenuItem, 'column' => $column]);
    }

    public function store(MenuItemRequest $request): RedirectResponse
    {
        $column = $request->column();

        if ($this->menu->isFull($column)) {
            return $this->back('Er passen geen links meer bij. Verwijder er eerst een.', 'error');
        }

        $item = $this->menu->add($request->validated('label'), $request->link(), $column);

        return $this->back("{$item->label} is toegevoegd.", focus: "item:{$item->id}:edit");
    }

    public function edit(MenuItem $menuItem): View
    {
        return view('panel.content.menu.item-form', ['item' => $menuItem, 'column' => null]);
    }

    public function update(MenuItemRequest $request, MenuItem $menuItem): RedirectResponse
    {
        $this->menu->update($menuItem, ['label' => $request->validated('label'), 'link' => $request->link()]);

        return $this->back("{$menuItem->label} is opgeslagen.", focus: "item:{$menuItem->id}:edit");
    }

    public function destroy(MenuItem $menuItem): RedirectResponse
    {
        $next = $this->menu->neighbour($menuItem);
        $list = $menuItem->menu_column_id ?? 'header';
        $this->menu->delete($menuItem);

        return $this->back("{$menuItem->label} is verwijderd.", focus: $next === null ? "add:{$list}" : "item:{$next->id}:edit");
    }

    public function move(Request $request, MenuItem $menuItem): RedirectResponse
    {
        $direction = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction'];
        $this->menu->move($menuItem, $direction);
        $where = $direction === 'up' ? 'omhoog' : 'omlaag';

        return $this->back("{$menuItem->label} is {$where} gezet.", focus: "item:{$menuItem->id}:{$direction}");
    }

    public function visibility(Request $request, MenuItem $menuItem): RedirectResponse
    {
        $this->menu->update($menuItem, ['is_visible' => $request->boolean('visible')]);

        return $this->back(
            $menuItem->is_visible ? "{$menuItem->label} is zichtbaar." : "{$menuItem->label} is verborgen.",
            focus: "item:{$menuItem->id}:visibility",
        );
    }

    public function button(MenuButtonRequest $request): RedirectResponse
    {
        $this->settings->save($request->settings());

        return $this->back('De knop is opgeslagen.', focus: 'button');
    }

    public function copyright(Request $request): RedirectResponse
    {
        $data = $request->validate(
            ['copyright' => ['nullable', 'string', 'max:200', 'not_regex:/[\x00-\x1f\x7f]/']],
            attributes: ['copyright' => 'tekst onderaan'],
        );
        $this->settings->save(['footer_copyright' => (string) ($data['copyright'] ?? '')]);

        return $this->back('De tekst onderaan is opgeslagen.', focus: 'copyright');
    }

    private function back(string $message, string $type = 'success', ?string $focus = null): RedirectResponse
    {
        return to_route('panel.menu.index')->with([$type => $message, 'menu_focus' => $focus]);
    }
}
