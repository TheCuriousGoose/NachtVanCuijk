<?php

namespace App\Http\Controllers\Panel\Content;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Content\MenuColumnRequest;
use App\Models\MenuColumn;
use App\Services\Settings\SiteMenu;
use Illuminate\Http\RedirectResponse;

class MenuColumnController extends Controller
{
    public function __construct(private SiteMenu $menu) {}

    public function store(): RedirectResponse
    {
        $column = $this->menu->addColumn(null);

        return $column === null
            ? $this->back('Er passen geen kolommen meer bij.', 'error')
            : $this->back('De kolom is toegevoegd. Zet er een link in, anders is er niets te zien.', focus: "column:{$column->id}");
    }

    public function update(MenuColumnRequest $request, MenuColumn $menuColumn): RedirectResponse
    {
        $this->menu->renameColumn($menuColumn, $request->validated('heading'));

        return $this->back('De kop is opgeslagen.', focus: "column:{$menuColumn->id}");
    }

    public function destroy(MenuColumn $menuColumn): RedirectResponse
    {
        $this->menu->deleteColumn($menuColumn);

        return $this->back('De kolom is verwijderd.', focus: 'columns');
    }

    private function back(string $message, string $type = 'success', ?string $focus = null): RedirectResponse
    {
        return to_route('panel.menu.index')->with([$type => $message, 'menu_focus' => $focus]);
    }
}
