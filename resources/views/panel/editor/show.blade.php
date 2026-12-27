{{-- The visual page editor: the real page in the middle, a bar above it and a panel beside it. Without the panel menu. --}}
@php
    use App\Enums\BlockPage;

    $current = $page instanceof BlockPage ? $page : BlockPage::from($page);
    $icons = [
        'arrow-up', 'arrow-down', 'bold', 'link', 'heading', 'list', 'chevron-up', 'chevron-down', 'copy', 'external-link', 'eye', 'eye-off',
        'grip-vertical', 'image', 'image-plus', 'info', 'lock', 'plus', 'sliders-horizontal', 'trash-2', 'triangle-alert', 'x',
        // One per kind of block.
        'armchair', 'columns-3', 'gamepad-2', 'heart-handshake', 'history', 'images', 'layout-list', 'list-ordered', 'mail',
        'megaphone', 'panel-top', 'star', 'clipboard-pen', 'clipboard-check', 'trophy', 'file-text',
    ];
@endphp
<!doctype html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $current->label() }} bewerken - Panel - Nacht van Cuijk</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('images/panel/logo.ico') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;600;700;800&display=swap">
    @vite(['resources/css/editor.css', 'resources/js/editor/main.js'])
</head>
<body class="editor" data-editor-loading data-editor-key="{{ $event->getKey() }}:{{ $current->value }}" data-editor-login="{{ route('panel.login') }}">
    <h1 class="editor-sr-only">Pagina {{ $current->label() }} bewerken, {{ $event->select_label }}</h1>

    <noscript>
        <p class="editor__noscript">Bewerken in de pagina werkt niet zonder JavaScript. <a href="{{ $config['urls']['simple'] }}">Gebruik het eenvoudige formulier</a>.</p>
    </noscript>

    <header class="editor-bar">
        <div class="editor-bar__group editor-bar__group--start">
            <a class="button button--quiet button--small editor-bar__back" href="{{ route('panel.pages.index', [$event, $current->value]) }}" data-editor-leave title="Terug naar Pagina's">
                <x-icon name="arrow-left" /><span class="editor-bar__wide">Pagina's</span><span class="editor-sr-only">Terug naar Pagina's</span>
            </a>
            <label class="editor-bar__page">
                <span class="editor-sr-only">Welke pagina</span>
                <select class="form-input editor-bar__select" data-editor-pages>
                    @foreach (BlockPage::cases() as $choice)
                        <option value="{{ $config['urls']['pages'][$choice->value] ?? route('panel.editor.show', [$event, $choice->value]) }}" @selected($choice === $current)>{{ $choice->label() }}</option>
                    @endforeach
                </select>
            </label>
            @unless ($config['isActive'])
                <span class="panel-badge panel-badge--warning editor-bar__inactive" title="{{ $event->select_label }} is niet de actieve editie.">Nog niet op de website</span>
            @endunless
        </div>

        <div class="editor-bar__group editor-bar__group--tools">
            <button type="button" class="button button--secondary button--small editor-bar__add" data-editor-add aria-haspopup="dialog">
                <x-icon name="plus" /><span class="editor-bar__wide">Blok toevoegen</span><span class="editor-sr-only">Blok toevoegen</span>
            </button>
            <button type="button" class="button button--quiet button--small editor-icon-button" data-editor-undo aria-label="Ongedaan maken" title="Ongedaan maken (Ctrl+Z)"><x-icon name="undo-2" /></button>
            <button type="button" class="button button--quiet button--small editor-icon-button" data-editor-redo aria-label="Opnieuw" title="Opnieuw (Ctrl+Shift+Z)"><x-icon name="redo-2" /></button>
            <div class="editor-bar__widths" role="group" aria-label="Voorbeeld van de breedte">
                <button type="button" class="editor-bar__width" data-editor-width="desktop" aria-pressed="true" title="Zoals op een computer"><x-icon name="monitor" /><span class="editor-bar__label">Computer</span></button>
                <button type="button" class="editor-bar__width" data-editor-width="phone" aria-pressed="false" title="Zoals op een telefoon"><x-icon name="smartphone" /><span class="editor-bar__label">Telefoon</span></button>
            </div>
        </div>

        <div class="editor-bar__group editor-bar__group--end">
            <p class="editor-bar__state" role="status" data-editor-state></p>
            <a class="button button--secondary button--small editor-bar__preview" href="{{ $config['urls']['preview'] }}" target="_blank" rel="noopener" data-editor-preview>Voorbeeld</a>
            <button type="button" class="button button--small editor-bar__publish" data-editor-publish title="Zet je wijzigingen op de website">Bijwerken</button>
            <details class="editor-menu" data-editor-menu>
                <summary class="button button--quiet button--small editor-icon-button" aria-label="Meer" title="Meer"><x-icon name="ellipsis" /></summary>
                <div class="editor-menu__list">
                    <a class="editor-menu__item editor-menu__item--narrow" href="{{ $config['urls']['preview'] }}" target="_blank" rel="noopener" data-editor-preview>Voorbeeld bekijken</a>
                    <button type="button" class="editor-menu__item" data-editor-discard>Concept weggooien</button>
                    <a class="editor-menu__item" href="{{ $config['urls']['simple'] }}" data-editor-leave>Eenvoudig formulier</a>
                </div>
            </details>
        </div>
    </header>

    <div class="editor-banners" data-editor-banners></div>

    <main class="editor-main">
        <div class="editor-stage" data-editor-stage data-width="desktop">
            <p class="editor-stage__loading">De pagina wordt geladen…</p>
            <div class="editor-stage__frame">
                <iframe class="editor-stage__page" data-editor-iframe title="De pagina zoals hij op de website komt. Klik op een tekst om hem aan te passen."></iframe>
            </div>
        </div>

        <aside class="editor-sidebar" data-editor-sidebar aria-label="Instellingen">
            <div class="editor-sidebar__head">
                <div class="editor-sidebar__tabs" role="tablist">
                    <button type="button" class="editor-sidebar__tab" role="tab" id="editor-tab-block" aria-controls="editor-panel-block" aria-selected="true" data-tab="block">Blok</button>
                    <button type="button" class="editor-sidebar__tab" role="tab" id="editor-tab-overview" aria-controls="editor-panel-overview" aria-selected="false" tabindex="-1" data-tab="overview">Overzicht</button>
                </div>
                <button type="button" class="editor-sidebar__sheet" data-editor-sheet aria-expanded="false">
                    <span class="editor-sidebar__current" data-sheet-name></span><span data-sheet-label>Openen</span>
                </button>
            </div>
            <div class="editor-sidebar__scroll" data-editor-scroll>
                <div class="editor-sidebar__panel" role="tabpanel" id="editor-panel-block" aria-labelledby="editor-tab-block" data-editor-panel="block"></div>
                <div class="editor-sidebar__panel" role="tabpanel" id="editor-panel-overview" aria-labelledby="editor-tab-overview" data-editor-panel="overview" hidden></div>
            </div>
        </aside>
    </main>

    <div class="editor-sr-only" aria-live="polite" data-editor-live></div>
    <div class="editor-toasts" role="status" data-editor-toasts></div>

    <dialog class="editor-dialog editor-dialog--inserter" data-editor-inserter aria-labelledby="editor-inserter-title">
        <div class="editor-dialog__head">
            <h2 class="editor-dialog__title" id="editor-inserter-title">Blok toevoegen</h2>
            <form method="dialog"><button class="button button--quiet button--small editor-icon-button" aria-label="Sluiten"><x-icon name="x" /></button></form>
        </div>
        <label class="editor-sr-only" for="editor-search">Zoek een blok</label>
        <input class="form-input" type="search" id="editor-search" placeholder="Zoek, bijvoorbeeld foto" autocomplete="off" data-inserter-search>
        <ul class="editor-types" data-inserter-list></ul>
        <p class="editor-field__help" data-inserter-empty hidden>Geen blok gevonden. Sommige blokken kunnen maar een keer op een pagina.</p>
    </dialog>

    <dialog class="editor-dialog" data-editor-link aria-labelledby="editor-link-title">
        <form method="dialog" novalidate>
            <h2 class="editor-dialog__title" id="editor-link-title">Link</h2>
            <div class="editor-field">
                <label class="editor-field__label" for="editor-link-url">Waar gaat de link heen?</label>
                <input class="form-input" type="text" id="editor-link-url" list="editor-links" autocomplete="off" inputmode="url" placeholder="Kies een pagina of plak een adres" data-link-url>
                <p class="editor-field__error" data-link-error hidden>Vul een adres in dat begint met /, https:// of mailto:</p>
            </div>
            <div class="editor-dialog__actions">
                <button class="button button--small" value="save">Link opslaan</button>
                <button class="button button--secondary button--small" value="remove" data-link-remove formnovalidate>Link weghalen</button>
                <button class="button button--quiet button--small" value="cancel" formnovalidate>Annuleren</button>
            </div>
        </form>
    </dialog>

    <dialog class="editor-dialog" data-editor-confirm aria-labelledby="editor-confirm-title">
        <form method="dialog">
            <h2 class="editor-dialog__title" id="editor-confirm-title" data-confirm-title></h2>
            <p data-confirm-text></p>
            <div class="editor-dialog__actions">
                <button class="button button--small" value="yes" data-confirm-yes></button>
                <button class="button button--secondary button--small" value="no" data-confirm-no autofocus></button>
            </div>
        </form>
    </dialog>

    <datalist id="editor-links">
        @foreach ($config['linkSuggestions'] ?? [] as $suggestion)
            @if (is_array($suggestion))
                <option value="{{ $suggestion['url'] ?? $suggestion['value'] ?? '' }}">{{ $suggestion['label'] ?? '' }}</option>
            @else
                <option value="{{ $suggestion }}"></option>
            @endif
        @endforeach
    </datalist>

    <input type="file" accept="image/jpeg,image/png,image/webp" data-editor-file hidden>

    {{-- The script copies these, so that the icons come from one place. --}}
    @foreach ($icons as $name)
        <template data-editor-icon="{{ $name }}"><x-icon :name="$name" /></template>
    @endforeach

    <script type="application/json" id="editor-config">{!! json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
</body>
</html>
