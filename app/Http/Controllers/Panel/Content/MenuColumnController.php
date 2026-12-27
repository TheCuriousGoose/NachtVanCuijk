<?php

namespace App\Http\Controllers\Panel\Content;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Content\MenuColumnRequest;
use App\Models\MenuColumn;
use App\Services\Settings\SiteMenu;
use Illuminate\Http\RedirectResponse;

/** The columns of links in the footer. */
class MenuColumnController extends Controller
{
    public function __construct(private SiteMenu $menu) {}

    public function store(): RedirectResponse
    {
        return $this->menu->addColumn(null) === null
            ? $this->back('Er passen geen kolommen meer bij.', 'error')
            : $this->back('De kolom is toegevoegd. Zet er een link in, anders is er niets te zien.');
    }

    public function update(MenuColumnRequest $request, MenuColumn $menuColumn): RedirectResponse
    {
        $this->menu->renameColumn($menuColumn, $request->validated('heading'));

        return $this->back('De kop is opgeslagen.');
    }

    public function destroy(MenuColumn $menuColumn): RedirectResponse
    {
        $this->menu->deleteColumn($menuColumn);

        return $this->back('De kolom is verwijderd.');
    }

    private function back(string $message, string $type = 'success'): RedirectResponse
    {
        return to_route('panel.menu.index')->with($type, $message);
    }
}
