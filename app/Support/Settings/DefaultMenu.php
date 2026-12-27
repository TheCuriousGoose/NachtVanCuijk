<?php

namespace App\Support\Settings;

use App\Models\MenuColumn;
use App\Models\MenuItem;
use Illuminate\Database\Eloquent\Collection;

/** The menu and footer as they were before they could be changed. */
final class DefaultMenu
{
    /** Home only shows on phones; on wide screens the logo is the way home. */
    private const HEADER = [
        'Home' => 'page:home',
        'Over ons' => 'page:about',
        'Competities' => 'page:competitions',
        'Make-A-Wish' => 'page:make-a-wish',
        'Contact' => 'page:contact',
    ];

    private const FOOTER = [
        [
            'Over ons' => 'page:about',
            'Inschrijven' => 'page:signup',
            'Competities' => 'page:competitions',
            'Make-A-Wish' => 'page:make-a-wish',
            'Contact' => 'page:contact',
        ],
        [
            'Instagram' => '{instagram}',
            'Discord' => '{discord}',
            'Facebook' => '{facebook}',
            'Algemene voorwaarden' => 'page:terms',
        ],
    ];

    /** Writes the menu to the database. */
    public static function store(): void
    {
        foreach (self::header() as $item) {
            $item->save();
        }

        foreach (self::columns() as $column) {
            $column->save();

            foreach ($column->items as $item) {
                $item->menu_column_id = $column->getKey();
                $item->save();
            }
        }
    }

    /** @return Collection<int, MenuItem> unsaved */
    public static function header(): Collection
    {
        return self::items(MenuItem::HEADER, self::HEADER);
    }

    /** @return Collection<int, MenuColumn> unsaved, each with its items */
    public static function columns(): Collection
    {
        return new Collection(array_map(
            fn (array $links, int $index) => (new MenuColumn(['position' => $index + 1]))
                ->setRelation('items', self::items(MenuItem::FOOTER, $links)),
            self::FOOTER,
            array_keys(self::FOOTER),
        ));
    }

    /**
     * @param  array<string, string>  $links  label => link
     * @return Collection<int, MenuItem>
     */
    private static function items(string $menu, array $links): Collection
    {
        $position = 0;
        $items = [];

        foreach ($links as $label => $link) {
            $items[] = new MenuItem(['menu' => $menu, 'label' => $label, 'link' => $link, 'position' => ++$position]);
        }

        return new Collection($items);
    }
}
