{{-- One item of a block. $key numbers the row in the form; $item without id is the empty row for a new one. --}}
@php
    $prefix = "items[{$key}]";
    $name = fn (string $field): string => "{$prefix}[{$field}]";
    $isNew = ! $item->exists;
    $single = $type === \App\Enums\BlockType::CallToAction;
    $noun = match ($type) {
        \App\Enums\BlockType::Facts => 'Weetje',
        \App\Enums\BlockType::Steps => 'Stap',
        \App\Enums\BlockType::Photos => 'Foto',
        \App\Enums\BlockType::Columns => 'Kolom',
        default => 'Andere tekst',
    };
    $titleLabel = match ($type) {
        \App\Enums\BlockType::Facts => 'Groot',
        \App\Enums\BlockType::Photos => 'Bijschrift onder de foto',
        \App\Enums\BlockType::Columns, \App\Enums\BlockType::CallToAction => 'Kop',
        default => 'Titel',
    };
    $heading = $single ? $noun : ($isNew ? 'Nieuw: '.mb_strtolower($noun) : $noun.' '.$number);
@endphp
<fieldset @class(['block-editor__item', 'block-editor__item--new' => $isNew])>
    <legend class="block-editor__legend">{{ $heading }}</legend>
    @unless ($isNew)
        <input type="hidden" name="{{ $name('id') }}" value="{{ $item->id }}">
    @endunless
    @error("items.{$key}.id")
        <p class="panel-form__error">{{ $message }}</p>
    @enderror

    @if (in_array('title', $type->itemFields(), true))
        <x-form.field :name="$name('title')" :label="$titleLabel">
            <x-form.input :value="$item->title" maxlength="255" />
        </x-form.field>
    @endif
    @if (in_array('body', $type->itemFields(), true))
        <x-form.field :name="$name('body')" :label="$type === \App\Enums\BlockType::Facts ? 'Uitleg' : 'Tekst'">
            <x-form.textarea :value="$item->body" :rows="$type === \App\Enums\BlockType::Facts ? 1 : 3" />
        </x-form.field>
    @endif
    @if (in_array('icon', $type->itemFields(), true))
        @php($chosen = old("items.{$key}.icon", $item->icon?->value))
        <fieldset class="panel-icons">
            <legend class="panel-icons__legend">Plaatje</legend>
            <label class="panel-icons__choice">
                <input class="panel-icons__radio" type="radio" name="{{ $name('icon') }}" value="" @checked(blank($chosen))>
                <span class="panel-icons__label">Geen</span>
            </label>
            @foreach (collect(\App\Enums\BlockIcon::cases())->groupBy(fn (\App\Enums\BlockIcon $icon) => $icon->group()) as $group => $icons)
                <p class="panel-icons__group">{{ $group }}</p>
                @foreach ($icons as $icon)
                    <label class="panel-icons__choice">
                        <input class="panel-icons__radio" type="radio" name="{{ $name('icon') }}" value="{{ $icon->value }}" @checked($chosen === $icon->value)>
                        @if ($icon->symbol())
                            <x-icon :name="$icon->symbol()" class="panel-icons__image panel-icons__image--line" />
                        @else
                            <img class="panel-icons__image" src="{{ asset($icon->path()) }}" width="48" height="48" loading="lazy" alt="">
                        @endif
                        <span class="panel-icons__label">{{ $icon->label() }}</span>
                    </label>
                @endforeach
            @endforeach
        </fieldset>
    @endif
    @if (in_array('image_path', $type->itemFields(), true))
        <x-panel.photo-field :prefix="$prefix" :image="$item->image()" :alt="$item->image_alt" :focus="$item->image_focus" :removable="$type !== \App\Enums\BlockType::Photos" :logos="$type === \App\Enums\BlockType::Columns" />
    @endif
    @if (in_array('link_url', $type->itemFields(), true))
        <x-form.field :name="$name('link_label')" label="Linktekst">
            <x-form.input :value="$item->link_label" maxlength="100" />
        </x-form.field>
        <x-form.field :name="$name('link_url')" label="Link" :hint="'Een pagina van deze site (zoals '.route('signup.create', absolute: false).') of een https:// adres.'">
            <x-form.input :value="$item->link_url" maxlength="2048" list="pages" />
        </x-form.field>
    @endif

    @if (! $isNew && ! $single)
        <div class="block-editor__tools">
            <x-button variant="quiet small" name="action" :value="'up:'.$item->id" :disabled="$number === 1" :aria-label="$heading.' omhoog'">Omhoog</x-button>
            <x-button variant="quiet small" name="action" :value="'down:'.$item->id" :disabled="$number === $count" :aria-label="$heading.' omlaag'">Omlaag</x-button>
            <x-form.checkbox :name="$name('remove')" label="Verwijderen bij opslaan" />
        </div>
    @endif
</fieldset>
