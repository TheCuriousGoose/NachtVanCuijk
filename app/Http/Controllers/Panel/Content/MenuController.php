<?php

namespace App\Http\Controllers\Panel\Content;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Content\MenuButtonRequest;
use App\Http\Requests\Panel\Content\MenuColumnRequest;
use App\Http\Requests\Panel\Content\MenuItemRequest;
use App\Models\MenuColumn;
use App\Models\MenuItem;
use App\Services\Settings\SiteMenu;
use App\Services\Settings\SiteSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Menu en footer: the links around every page of the website. */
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

        return view('panel.content.menu.form', ['item' => new MenuItem, 'column' => $column]);
    }

    public function store(MenuItemRequest $request): RedirectResponse
    {
        $column = $request->column();

        if ($this->menu->isFull($column)) {
            return $this->back('Er passen geen links meer bij. Verwijder er eerst een.', 'error');
        }

        $item = $this->menu->add($request->validated('label'), $request->link(), $column);

        return $this->back("{$item->label} is toegevoegd.");
    }

    public function edit(MenuItem $menuItem): View
    {
        return view('panel.content.menu.form', ['item' => $menuItem, 'column' => null]);
    }

    public function update(MenuItemRequest $request, MenuItem $menuItem): RedirectResponse
    {
        $this->menu->update($menuItem, ['label' => $request->validated('label'), 'link' => $request->link()]);

        return $this->back("{$menuItem->label} is opgeslagen.");
    }

    public function destroy(MenuItem $menuItem): RedirectResponse
    {
        $this->menu->delete($menuItem);

        return $this->back("{$menuItem->label} is verwijderd.");
    }

    public function move(Request $request, MenuItem $menuItem): RedirectResponse
    {
        $this->menu->move($menuItem, $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction']);

        return $this->back();
    }

    public function visibility(Request $request, MenuItem $menuItem): RedirectResponse
    {
        $this->menu->update($menuItem, ['is_visible' => $request->boolean('visible')]);

        return $this->back($menuItem->is_visible ? "{$menuItem->label} is zichtbaar." : "{$menuItem->label} is verborgen.");
    }

    public function button(MenuButtonRequest $request): RedirectResponse
    {
        $this->settings->save($request->settings());

        return $this->back('De knop is opgeslagen.');
    }

    public function copyright(Request $request): RedirectResponse
    {
        $data = $request->validate(
            ['copyright' => ['nullable', 'string', 'max:200', 'not_regex:/[\x00-\x1f\x7f]/']],
            attributes: ['copyright' => 'tekst onderaan'],
        );
        $this->settings->save(['footer_copyright' => (string) ($data['copyright'] ?? '')]);

        return $this->back('De tekst onderaan is opgeslagen.');
    }

    public function storeColumn(): RedirectResponse
    {
        return $this->menu->addColumn(null) === null
            ? $this->back('Er passen geen kolommen meer bij.', 'error')
            : $this->back('De kolom is toegevoegd. Zet er een link in, anders is er niets te zien.');
    }

    public function updateColumn(MenuColumnRequest $request, MenuColumn $menuColumn): RedirectResponse
    {
        $this->menu->renameColumn($menuColumn, $request->validated('heading'));

        return $this->back('De kop is opgeslagen.');
    }

    public function destroyColumn(MenuColumn $menuColumn): RedirectResponse
    {
        $this->menu->deleteColumn($menuColumn);

        return $this->back('De kolom is verwijderd.');
    }

    private function back(?string $message = null, string $type = 'success'): RedirectResponse
    {
        $redirect = to_route('panel.menu.index');

        return $message === null ? $redirect : $redirect->with($type, $message);
    }
}
