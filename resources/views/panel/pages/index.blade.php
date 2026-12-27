@php
    use App\Enums\BlockPage;
    use App\Enums\BlockType;
    use App\Support\EditionText;

    // One line that tells blocks of the same kind apart.
    $summary = function ($block) use ($event): string {
        if ($block->type === BlockType::Photos) {
            $photos = $block->items->count().($block->items->count() === 1 ? ' foto' : " foto's");

            return filled($block->title) ? EditionText::plain($block->title, $event).' ('.$photos.')' : $photos;
        }

        $text = filled($block->title) ? $block->title : $block->items->pluck('title')->filter()->implode(', ');

        return $text === '' ? 'Nog niets ingevuld' : \Illuminate\Support\Str::limit(EditionText::plain($text, $event), 90);
    };
@endphp
<x-layouts.panel title="Pagina's">
    <x-panel.page-header title="Pagina's">
        <x-button :href="route('panel.pages.preview', [$event, $page->value])" variant="small" target="_blank">Voorbeeld bekijken</x-button>
        <x-button :href="route('panel.events.index')" variant="quiet small">Andere editie</x-button>
    </x-panel.page-header>

    <p class="pages__edition">
        <strong>{{ $event->select_label }}</strong>.
        {{ $event->is_active ? 'Dit is de actieve editie: wat je hier opslaat staat meteen op de website.' : 'Deze editie staat niet op de website. Pas rustig aan en bekijk het voorbeeld.' }}
    </p>

    <x-alert type="success" :message="session('success')" />
    <x-alert type="error" :message="session('error')" />

    <nav class="pages__tabs" aria-label="Pagina kiezen">
        @foreach (BlockPage::cases() as $tab)
            <a class="pages__tab" href="{{ route('panel.pages.index', [$event, $tab->value]) }}" @if ($tab === $page) aria-current="page" @endif>{{ $tab->label() }}</a>
        @endforeach
    </nav>

    <ol class="pages__list">
        @forelse ($blocks as $block)
            @php
                $image = $block->image() ?? $block->items->first(fn ($item) => filled($item->image_path))?->image();
                $isHero = $block->type === BlockType::Hero;
                $name = $block->type->label().': '.$summary($block);
                $firstMovable = $loop->first || $blocks[$loop->index - 1]->type === BlockType::Hero;
            @endphp
            <li @class(['pages__block', 'pages__block--hidden' => ! $block->is_visible])>
                <div @class(['pages__thumb', 'pages__thumb--empty' => ! $image])>
                    @if ($image)
                        <img @class(['pages__shot', 'pages__shot--logo' => $block->type === BlockType::Columns && $image->width > 2.5 * $image->height]) src="{{ $image->src }}" srcset="{{ $image->srcset }}" sizes="6rem" width="{{ $image->width }}" height="{{ $image->height }}" loading="lazy" alt="">
                    @endif
                </div>
                <div class="pages__text">
                    <h2 class="pages__name">
                        {{ $block->type->label() }}
                        <x-panel.badge :tone="$block->is_visible ? 'success' : 'warning'">{{ $block->is_visible ? 'Zichtbaar' : 'Verborgen' }}</x-panel.badge>
                    </h2>
                    <p class="pages__summary">{{ $summary($block) }}</p>
                </div>
                <div class="panel-actions pages__actions">
                    <x-button :href="route('panel.blocks.edit', [$event, $block])" variant="secondary small" :aria-label="'Bewerken: '.$name">Bewerken</x-button>
                    @unless ($isHero)
                        @foreach (['up' => ['Omhoog', $firstMovable], 'down' => ['Omlaag', $loop->last]] as $direction => [$label, $stuck])
                            <form method="POST" action="{{ route('panel.blocks.move', [$event, $block]) }}">
                                @csrf
                                <input type="hidden" name="direction" value="{{ $direction }}">
                                <x-button variant="quiet small" :disabled="$stuck" :aria-label="$label.': '.$name">{{ $label }}</x-button>
                            </form>
                        @endforeach
                        <form method="POST" action="{{ route('panel.blocks.visibility', [$event, $block]) }}">
                            @csrf
                            <input type="hidden" name="visible" value="{{ $block->is_visible ? '0' : '1' }}">
                            <x-button variant="quiet small" :aria-label="($block->is_visible ? 'Verbergen: ' : 'Tonen: ').$name">{{ $block->is_visible ? 'Verbergen' : 'Tonen' }}</x-button>
                        </form>
                        @unless ($block->type->isSingle())
                            <form method="POST" action="{{ route('panel.blocks.duplicate', [$event, $block]) }}">
                                @csrf
                                <x-button variant="quiet small" :aria-label="'Dupliceren: '.$name">Dupliceren</x-button>
                            </form>
                        @endunless
                        <x-panel.confirm :id="'delete-block-'.$block->id" :action="route('panel.blocks.destroy', [$event, $block])" method="DELETE" title="Blok verwijderen?" label="Verwijderen" danger>
                            <p>{{ $name }} wordt van de pagina gehaald, met de teksten en foto's. Alleen even niet tonen kan met Verbergen.</p>
                        </x-panel.confirm>
                    @endunless
                </div>
            </li>
        @empty
            <li class="pages__empty">Deze pagina heeft nog geen blokken.</li>
        @endforelse
    </ol>

    <details class="pages__add">
        <summary class="pages__toggle">Blok toevoegen</summary>
        <ul class="pages__types">
            @foreach ($types as $type)
                <li class="pages__type">
                    <div>
                        <h3 class="pages__type-name">{{ $type->label() }}</h3>
                        <p class="pages__summary">{{ $type->description() }}</p>
                    </div>
                    <form method="POST" action="{{ route('panel.pages.store', [$event, $page->value]) }}">
                        @csrf
                        <input type="hidden" name="type" value="{{ $type->value }}">
                        <x-button variant="secondary small" :aria-label="'Toevoegen: '.$type->label()">Toevoegen</x-button>
                    </form>
                </li>
            @endforeach
        </ul>
    </details>
</x-layouts.panel>
