<?php

namespace App\Services\Settings;

use App\Models\MenuColumn;
use App\Models\MenuItem;
use App\Services\Cache\PublicContentCache;
use App\Support\Settings\DefaultMenuBuilder;
use App\Support\Settings\MenuLink;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class SiteMenu
{
    public const int HEADER_MAX = 7;

    public const int COLUMN_MAX = 3;

    public const int COLUMN_LINKS_MAX = 8;

    /** @var array{header: Collection<int, MenuItem>, columns: Collection<int, MenuColumn>}|null */
    private ?array $rows = null;

    public function __construct(private SiteSettings $settings, private readonly PublicContentCache $content) {}

    /** @return Collection<int, MenuItem> */
    public function headerItems(): Collection
    {
        return $this->rows()['header'];
    }

    /** @return Collection<int, MenuColumn> */
    public function columns(): Collection
    {
        return $this->rows()['columns'];
    }

    /** @return list<array{label: string, link: MenuLink}> */
    public function header(): array
    {
        return $this->shown($this->headerItems());
    }

    /** @return list<array{heading: ?string, links: list<array{label: string, link: MenuLink}>}> */
    public function footer(): array
    {
        $columns = [];

        foreach ($this->columns() as $column) {
            $links = $this->shown($column->items);

            if ($links !== []) {
                $columns[] = ['heading' => $column->heading, 'links' => $links];
            }
        }

        return $columns;
    }

    /** @return array{label: string, link: MenuLink}|null */
    public function button(): ?array
    {
        $label = trim($this->settings->get('header_button_label'));
        $link = MenuLink::resolve($this->settings->get('header_button_link'));

        return $this->settings->get('header_button_enabled') === '1' && $label !== '' && $link !== null
            ? ['label' => $label, 'link' => $link]
            : null;
    }

    public function isFull(?MenuColumn $column): bool
    {
        return $column === null
            ? $this->headerItems()->count() >= self::HEADER_MAX
            : $column->items()->count() >= self::COLUMN_LINKS_MAX;
    }

    public function neighbour(MenuItem $item): ?MenuItem
    {
        $items = $this->siblings($item->menu_column_id)->orderBy('position')->orderBy('id')->get()->values();
        $at = $items->search(fn (MenuItem $other) => $other->is($item));

        return $at === false ? null : ($items->get($at + 1) ?? $items->get($at - 1));
    }

    public function add(string $label, string $link, ?MenuColumn $column): MenuItem
    {
        return $this->change(fn () => MenuItem::create([
            'menu' => $column === null ? MenuItem::HEADER : MenuItem::FOOTER,
            'menu_column_id' => $column?->getKey(),
            'label' => $label,
            'link' => $link,
            'position' => (int) $this->siblings($column?->getKey())->max('position') + 1,
        ]));
    }

    /** @param array<string, mixed> $attributes */
    public function update(MenuItem $item, array $attributes): void
    {
        $this->change(fn () => $item->update($attributes));
    }

    public function delete(MenuItem $item): void
    {
        $this->change(fn () => $item->delete());
    }

    public function move(MenuItem $item, string $direction): void
    {
        $this->change(function () use ($item, $direction): void {
            $items = $this->siblings($item->menu_column_id)->orderBy('position')->orderBy('id')->get()->values();
            $from = $items->search(fn (MenuItem $other) => $other->is($item));
            $to = $from + ($direction === 'up' ? -1 : 1);

            if ($from === false || $to < 0 || $to >= $items->count()) {
                return;
            }

            $moved = $items->all();
            [$moved[$from], $moved[$to]] = [$moved[$to], $moved[$from]];

            foreach ($moved as $index => $other) {
                $other->update(['position' => $index + 1]);
            }
        });
    }

    public function addColumn(?string $heading): ?MenuColumn
    {
        return $this->change(fn () => MenuColumn::query()->count() >= self::COLUMN_MAX ? null : MenuColumn::create([
            'heading' => $heading,
            'position' => (int) MenuColumn::query()->max('position') + 1,
        ]));
    }

    public function renameColumn(MenuColumn $column, ?string $heading): void
    {
        $this->change(fn () => $column->update(['heading' => $heading]));
    }

    public function deleteColumn(MenuColumn $column): void
    {
        $this->change(function () use ($column): void {
            $column->items()->delete();
            $column->delete();
        });
    }

    public function forget(): void
    {
        $this->rows = null;
    }

    private function change(callable $change): mixed
    {
        $result = DB::transaction(fn () => $change());
        $this->forget();
        $this->content->flush();

        return $result;
    }

    private function siblings(?int $columnId)
    {
        return $columnId === null
            ? MenuItem::query()->where('menu', MenuItem::HEADER)
            : MenuItem::query()->where('menu_column_id', $columnId);
    }

    /**
     * @param  Collection<int, MenuItem>  $items
     * @return list<array{label: string, link: MenuLink}>
     */
    private function shown(Collection $items): array
    {
        $shown = [];

        foreach ($items as $item) {
            if ($item->is_visible && ($link = MenuLink::resolve($item->link)) !== null) {
                $shown[] = ['label' => $item->label, 'link' => $link];
            }
        }

        return $shown;
    }

    /** @return array{header: Collection<int, MenuItem>, columns: Collection<int, MenuColumn>} */
    private function rows(): array
    {
        // A page must not lose its menu when the database cannot be read.
        return $this->rows ??= rescue(
            fn () => $this->read(),
            fn () => ['header' => DefaultMenuBuilder::header(), 'columns' => DefaultMenuBuilder::columns()],
        );
    }

    /** @return array{header: Collection<int, MenuItem>, columns: Collection<int, MenuColumn>} */
    private function read(): array
    {
        $items = $this->content->models('menu.items', MenuItem::query()->orderBy('position')->orderBy('id'));
        $columns = $this->content->models('menu.columns', MenuColumn::query()->orderBy('position')->orderBy('id'));
        $columns->each(fn (MenuColumn $column) => $column->setRelation('items', $items->where('menu_column_id', $column->getKey())->values()));

        return ['header' => $items->where('menu', MenuItem::HEADER)->values(), 'columns' => $columns];
    }
}
