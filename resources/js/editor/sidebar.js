/* The panel beside the page: the settings of the selected block, and the list of all blocks. */
import { draggable } from './drag.js';
import { ITEM_WORDS, placeholderName } from './canvas.js';
import { findBlock, isFixed, isHero, moveRange, setField, target } from './model.js';
import { isSafeUrl, tidyUrl } from './richtext.js';
import { button, h, icon, typeIcon } from './ui.js';

const capital = (word) => word.replace(/^./, (letter) => letter.toUpperCase());

const FIELD_LABELS = { title: 'Titel', body: 'Tekst', button_label: 'Tekst op de knop', link_label: 'Tekst van de link' };

const ITEM_LABELS = {
    'facts.title': 'Getal of kort woord',
    'facts.body': 'Uitleg',
    'steps.title': 'Naam van de stap',
    'columns.title': 'Kop',
    'call-to-action.title': 'Titel',
    'call-to-action.body': 'Tekst',
};

export function createSidebar(app, root) {
    const tabs = [...root.querySelectorAll('[role="tab"]')];
    const panels = Object.fromEntries([...root.querySelectorAll('[data-editor-panel]')].map((panel) => [panel.dataset.editorPanel, panel]));
    const scroller = root.querySelector('[data-editor-scroll]');
    const toggle = root.querySelector('[data-editor-sheet]');
    const overviewLine = h('div', { class: 'editor-dropline' });
    overviewLine.hidden = true;
    let tab = 'block';
    let openItem = null;

    function setOpen(open) {
        root.classList.toggle('editor-sidebar--open', open);
        toggle.setAttribute('aria-expanded', String(open));
        toggle.querySelector('[data-sheet-label]').textContent = open ? 'Sluiten' : 'Openen';
    }

    function showTab(name, { focus = false } = {}) {
        tab = name;

        for (const button of tabs) {
            const active = button.dataset.tab === name;
            button.setAttribute('aria-selected', String(active));
            button.tabIndex = active ? 0 : -1;

            if (active && focus) {
                button.focus();
            }
        }

        for (const [key, panel] of Object.entries(panels)) {
            panel.hidden = key !== name;
        }

        refresh();
    }

    tabs.forEach((button, index) => {
        button.addEventListener('click', () => {
            showTab(button.dataset.tab);
            setOpen(true);
        });
        button.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
                event.preventDefault();
                showTab(tabs[(index + 1) % tabs.length].dataset.tab, { focus: true });
            }
        });
    });
    toggle.addEventListener('click', () => setOpen(!root.classList.contains('editor-sidebar--open')));

    /* Controls ---------------------------------------------------------------------------------- */

    const id = (name) => `editor-${name.replace(/[^a-zA-Z0-9_-]/g, '-')}`;

    function errorsUnder(blockKey, path) {
        return app.errorsFor(blockKey).filter((error) => error.path === path || error.path.startsWith(`${path}.`))
            .map((error) => h('p', { class: 'editor-field__error' }, icon('triangle-alert'), h('span', {}, error.message)));
    }

    function write(ref, value, path) {
        app.change((blocks) => setField(blocks, ref, value), { merge: `${ref.blockKey}.${path}`, sidebar: false, typing: true });
    }

    /** A labelled text field bound to one column of a block or item. */
    function input(ref, path, label, { multiline = false, help = null, list = null, maxlength = null, url = false } = {}) {
        const name = id(`${ref.blockKey}-${path}`);
        const owner = target(app.store.blocks, ref);
        const value = owner?.[ref.field] ?? '';
        const warning = h('p', { class: 'editor-field__error' });
        const check = (text) => {
            warning.hidden = !url || text === '' || isSafeUrl(text);
            warning.textContent = 'Begin met /, https:// of mailto:';
        };
        const control = h(multiline ? 'textarea' : 'input', {
            id: name,
            class: 'form-input editor-field__control',
            type: multiline ? null : 'text',
            rows: multiline ? '6' : null,
            list,
            maxlength,
            'data-focus-id': name,
            'data-bind': `${ref.blockKey}|${path}`,
            inputmode: url ? 'url' : null,
            autocomplete: 'off',
            onInput: (event) => {
                check(event.target.value);
                write(ref, event.target.value, path);
            },
            onBlur: (event) => {
                if (url) {
                    const tidy = tidyUrl(event.target.value);

                    if (tidy !== event.target.value) {
                        event.target.value = tidy;
                        check(tidy);
                        write(ref, tidy, path);
                    }
                }

                app.store.breakMerge();
            },
        });
        control.value = value;
        check(value);
        const errors = errorsUnder(ref.blockKey, path);

        if (errors.length) {
            control.setAttribute('aria-invalid', 'true');
        }

        return h('div', { class: 'editor-field' },
            h('label', { class: 'editor-field__label', for: name }, label),
            control,
            warning,
            errors,
            help ? h('p', { class: 'editor-field__help' }, help) : null);
    }

    const section = (title, ...children) => h('section', { class: 'editor-section' }, title ? h('h3', { class: 'editor-section__title' }, title) : null, ...children);

    const action = (focusId, label, iconName, onClick, extra = {}) => button({
        label, iconName, onClick, 'data-focus-id': focusId, ...extra,
    });

    /** Photo: preview, replace, remove, the part that must stay in sight and a description. */
    function photo(ref, image, path) {
        const name = id(`${ref.blockKey}-${path}`);
        const parts = [];

        if (!image?.path) {
            parts.push(
                action(`${name}-pick`, 'Foto kiezen', 'image-plus', () => app.pickPhoto(ref)),
                h('p', { class: 'editor-field__help' }, 'Je kunt een foto ook op de pagina slepen. JPG, PNG of WebP, tot 15 MB.'),
            );

            return h('div', { class: 'editor-photo-settings' }, parts, errorsUnder(ref.blockKey, path));
        }

        const position = app.config.focus.find((focus) => focus.value === (image.focus ?? 'center'));
        parts.push(
            h('img', { class: `editor-photo-settings__preview editor-photo-settings__preview--${position?.value ?? 'center'}`, src: image.url, alt: '' }),
            h('div', { class: 'editor-row' },
                action(`${name}-pick`, 'Foto vervangen', 'image-plus', () => app.pickPhoto(ref)),
                action(`${name}-remove`, 'Weghalen', 'trash-2', () => app.setPhoto(ref, null), { variant: 'quiet small' })),
            h('fieldset', { class: 'editor-focus' },
                h('legend', { class: 'editor-field__label' }, 'Welk deel moet in beeld blijven?'),
                h('div', { class: 'editor-focus__grid' }, app.config.focus.map((focus) => h('label', { class: 'editor-focus__cell', title: focus.label },
                    h('input', {
                        type: 'radio',
                        class: 'editor-focus__input',
                        name: `${name}-focus`,
                        value: focus.value,
                        'aria-label': focus.label,
                        'data-focus-id': `${name}-focus-${focus.value}`,
                        checked: (image.focus ?? 'center') === focus.value,
                        onChange: () => app.change((blocks) => {
                            target(blocks, ref).image.focus = focus.value;
                        }),
                    }),
                    h('span', { class: 'editor-focus__dot' }))))),
        );
        const altId = `${name}-alt`;
        const alt = h('input', {
            id: altId,
            class: 'form-input editor-field__control',
            type: 'text',
            maxlength: '255',
            'data-focus-id': altId,
            autocomplete: 'off',
            onInput: (event) => app.change((blocks) => {
                const owner = target(blocks, ref);

                if (owner?.image) {
                    owner.image.alt = event.target.value === '' ? null : event.target.value;
                }
            }, { merge: altId, sidebar: false, typing: true }),
        });
        alt.value = image.alt ?? '';
        parts.push(h('div', { class: 'editor-field' },
            h('label', { class: 'editor-field__label', for: altId }, 'Wat is er op de foto te zien?'),
            alt,
            h('p', { class: 'editor-field__help' }, 'Een korte zin voor mensen die de foto niet kunnen zien.')));

        return h('div', { class: 'editor-photo-settings' }, parts, errorsUnder(ref.blockKey, path));
    }

    /** The drawing above a step: two sets that should not be mixed within one block. */
    function iconPicker(block, item, number) {
        const groups = [...new Set(app.config.icons.map((choice) => choice.group ?? ''))];
        const name = id(`${block.key}-${item.key}-icon`);
        const choose = (value) => app.change((blocks) => setField(blocks, { blockKey: block.key, itemKey: item.key, field: 'icon' }, value));
        const option = (value, label, url) => h('label', { class: 'editor-icons__choice', title: label },
            h('input', {
                type: 'radio', class: 'editor-icons__input', name, value, 'aria-label': label,
                'data-focus-id': `${name}-${value || 'none'}`, checked: (item.icon ?? '') === value, onChange: () => choose(value),
            }),
            url ? h('img', { class: 'editor-icons__picture', src: url, alt: '' }) : h('span', { class: 'editor-icons__none' }, 'Geen'));

        return h('fieldset', { class: 'editor-icons' },
            h('legend', { class: 'editor-field__label' }, `Plaatje bij stap ${number}`),
            h('div', { class: 'editor-icons__set' }, option('', 'Geen plaatje', null)),
            groups.map((group) => [
                group ? h('p', { class: 'editor-icons__group' }, group) : null,
                h('div', { class: 'editor-icons__set' }, app.config.icons.filter((choice) => (choice.group ?? '') === group)
                    .map((choice) => option(choice.value, choice.label, choice.url))),
            ]),
            errorsUnder(block.key, `items.${item.key}.icon`));
    }

    function mixedIcons(block) {
        const groups = new Set(block.items
            .map((item) => app.config.icons.find((choice) => choice.value === item.icon)?.group)
            .filter(Boolean));

        return groups.size > 1
            ? h('p', { class: 'editor-note editor-note--warning' }, icon('triangle-alert'), h('span', {}, 'De plaatjes komen uit twee verschillende sets. Kies voor alle stappen uit dezelfde set, dat oogt rustiger.'))
            : null;
    }

    function itemCard(block, type, item, index) {
        const word = ITEM_WORDS[block.type] ?? 'onderdeel';
        const single = block.type === 'call-to-action';
        const name = `${capital(word)} ${index + 1}`;
        const summary = item.title || item.image?.alt || '';
        const base = `items.${item.key}`;
        const ref = (field) => ({ blockKey: block.key, itemKey: item.key, field });
        const body = [];

        for (const field of ['title', 'body']) {
            const path = `${base}.${field}`;

            // Normally typed in the page; here when the page has no place for it.
            if (type.itemFields.includes(field) && !app.canvas.hasField(block.key, path)) {
                body.push(input(ref(field), path, ITEM_LABELS[`${block.type}.${field}`] ?? FIELD_LABELS[field], {
                    multiline: field === 'body',
                    help: field === 'body' ? 'Dubbele sterretjes maken **vet**. Een lege regel begint een nieuwe alinea.' : null,
                }));
            } else {
                body.push(errorsUnder(block.key, path));
            }
        }

        if (type.itemFields.includes('icon')) {
            body.push(iconPicker(block, item, index + 1));
        }

        if (type.itemFields.includes('image_path')) {
            body.push(photo({ blockKey: block.key, itemKey: item.key }, item.image, `${base}.image`));
        }

        if (type.itemFields.includes('link_url')) {
            body.push(
                input(ref('link_label'), `${base}.link_label`, 'Tekst van de link', { maxlength: '100' }),
                input(ref('link_url'), `${base}.link_url`, 'Waar gaat de link heen?', { list: 'editor-links', url: true }),
            );
        }

        const count = block.items.length;
        const open = openItem === item.key || app.errorsFor(block.key).some((error) => error.path.startsWith(`${base}.`));
        const handle = button({ label: `${name} verslepen`, iconName: 'grip-vertical', iconOnly: true, variant: 'quiet small', class: 'editor-handle', tabindex: '-1' });
        const card = h('li', { class: 'editor-item', 'data-item-card': item.key },
            single ? null : h('div', { class: 'editor-item__bar' },
                handle,
                h('button', {
                    type: 'button',
                    class: 'editor-item__toggle',
                    'aria-expanded': String(open),
                    'data-focus-id': `item-${item.key}`,
                    onClick: () => {
                        openItem = open ? null : item.key;
                        app.select(block.key, open ? null : item.key, { keepTab: true });
                        refresh();
                    },
                }, item.image?.url ? h('img', { class: 'editor-item__thumb', src: item.image.url, alt: '' }) : null,
                h('span', { class: 'editor-item__name' }, name),
                h('span', { class: 'editor-item__summary' }, summary),
                icon(open ? 'chevron-up' : 'chevron-down')),
                action(`item-up-${item.key}`, `${name} eerder zetten`, 'arrow-up', () => app.moveItem(block.key, item.key, index - 1), { iconOnly: true, variant: 'quiet small', disabled: index === 0 }),
                action(`item-down-${item.key}`, `${name} later zetten`, 'arrow-down', () => app.moveItem(block.key, item.key, index + 1), { iconOnly: true, variant: 'quiet small', disabled: index === count - 1 }),
                action(`item-remove-${item.key}`, `${name} verwijderen`, 'trash-2', () => app.removeItem(block.key, item.key), { iconOnly: true, variant: 'quiet small' })),
            open || single ? h('div', { class: 'editor-item__body' }, body) : null);

        if (!single) {
            draggable(handle, {
                document,
                items: () => [...handle.closest('.editor-items').children],
                from: () => findBlock(app.store.blocks, block.key).items.findIndex((other) => other.key === item.key),
                line: showLine,
                scroller,
                onDrop: (from, to) => app.moveItem(block.key, item.key, to),
            });
        }

        return card;
    }

    function items(block, type) {
        if (!type?.itemFields.length) {
            return null;
        }

        const word = ITEM_WORDS[block.type] ?? 'onderdeel';
        const full = block.items.length >= type.maxItems;
        const cta = block.type === 'call-to-action';
        const title = cta ? 'Andere tekst bij veel aanmeldingen' : { facts: 'Weetjes', steps: 'Stappen', photos: "Foto's", columns: 'Kolommen' }[block.type] ?? 'Onderdelen';
        let add = null;

        if (block.type === 'photos') {
            add = action('add-items', "Foto's toevoegen", 'image-plus', () => app.pickPhotos(block.key), { disabled: full });
        } else if (!(cta && full)) {
            add = action('add-items', cta ? 'Andere tekst toevoegen' : `${capital(word)} toevoegen`, 'plus', () => app.addItem(block.key), { disabled: full });
        }

        return section(title,
            cta ? h('p', { class: 'editor-field__help' }, 'Vanaf 50 aanmeldingen komt deze titel en tekst in de plaats van de gewone. Laat leeg als dat niet nodig is.') : null,
            type.itemFields.includes('icon') ? mixedIcons(block) : null,
            block.items.length ? h('ol', { class: 'editor-items' }, block.items.map((item, index) => itemCard(block, type, item, index))) : null,
            add,
            full && !cta ? h('p', { class: 'editor-field__help' }, `In dit blok passen er hooguit ${type.maxItems}.`) : null,
            errorsUnder(block.key, 'items.count'));
    }

    function actions(block, type) {
        const blocks = app.store.blocks;
        const index = blocks.indexOf(block);
        const [min, max] = moveRange(blocks);

        if (isHero(block)) {
            if (app.config.heroFixed) {
                return h('p', { class: 'editor-note' }, icon('lock'), h('span', {}, 'De openingsfoto staat altijd bovenaan. Je kunt hem aanpassen, niet verplaatsen of weghalen.'));
            }

            return h('div', { class: 'editor-actions' },
                h('div', { class: 'editor-row' },
                    action('block-delete', 'Verwijderen', 'trash-2', () => app.removeBlock(block.key), { variant: 'danger small' })),
                h('p', { class: 'editor-note' }, icon('lock'), h('span', {}, 'De openingsfoto staat altijd bovenaan.')));
        }

        const fixed = isFixed(block, type);

        return h('div', { class: 'editor-actions' },
            h('div', { class: 'editor-row' },
                action('block-up', 'Omhoog', 'arrow-up', () => app.moveBlock(block.key, index - 1), { disabled: index <= min }),
                action('block-down', 'Omlaag', 'arrow-down', () => app.moveBlock(block.key, index + 1), { disabled: index >= max }),
                fixed ? null : action('block-hide', block.visible ? 'Verbergen' : 'Weer tonen', block.visible ? 'eye-off' : 'eye', () => app.toggleBlock(block.key)),
                !fixed && app.canAdd(block.type) ? action('block-duplicate', 'Dupliceren', 'copy', () => app.duplicateBlock(block.key)) : null,
                fixed ? null : action('block-delete', 'Verwijderen', 'trash-2', () => app.removeBlock(block.key), { variant: 'danger small' })),
            fixed ? h('p', { class: 'editor-note' }, icon('lock'), h('span', {}, 'Hoort vast bij deze pagina. Je kunt de teksten aanpassen en het blok verplaatsen.')) : null,
            block.visible ? null : h('p', { class: 'editor-note editor-note--warning' }, icon('eye-off'), h('span', {}, 'Dit blok is verborgen: bezoekers zien het niet.')));
    }

    function source(type) {
        if (!type?.source) {
            return null;
        }

        return section('Waar komt de inhoud vandaan?',
            h('p', {}, type.source.text),
            type.source.links.length ? h('ul', { class: 'editor-links' }, type.source.links.map((link) => h('li', {},
                h('a', { href: link.url, target: '_blank', rel: 'noopener' }, link.label, ' ', icon('external-link'))))) : null,
            type.source.links.length ? h('p', { class: 'editor-field__help' }, 'De links openen in een nieuw tabblad. Herlaad daarna deze pagina om het resultaat te zien.') : null);
    }

    function placeholders() {
        return h('details', { class: 'editor-details' },
            h('summary', {}, 'Datum, tijd of locatie invoegen'),
            h('p', { class: 'editor-field__help' }, 'Klik in een tekst op de pagina en kies "Invoegen". Zo\'n woord verandert vanzelf mee met de editie. Typ je het zelf, dan zijn dit de codes:'),
            h('ul', { class: 'editor-tokens' }, app.config.placeholders.map((placeholder) => h('li', {},
                h('code', {}, placeholder.token), ` ${placeholderName(placeholder)}: ${placeholder.value}`))));
    }

    function blockPanel() {
        const block = app.selected ? findBlock(app.store.blocks, app.selected.blockKey) : null;

        if (!block) {
            return [
                h('p', { class: 'editor-intro' }, 'Klik in de pagina op een tekst om hem aan te passen, of op een blok voor de instellingen.'),
                h('ul', { class: 'editor-tips' },
                    h('li', {}, 'Met de knop + voeg je een nieuw blok toe.'),
                    h('li', {}, 'Vergissing? Gebruik "Ongedaan maken" (Ctrl+Z).'),
                    h('li', {}, app.config.isActive
                        ? 'Bezoekers zien niets tot je op "Op de website zetten" klikt.'
                        : 'Deze editie staat niet op de website. Bewaar je werk met "Opslaan voor deze editie".')),
                placeholders(),
            ];
        }

        const type = app.type(block.type);
        const fields = type?.fields ?? [];
        const texts = [];

        // Texts are typed in the page. Here are those the page has no place for.
        for (const field of ['title', 'body']) {
            if (fields.includes(field) && app.canvas.ready && !app.canvas.hasField(block.key, field)) {
                texts.push(input({ blockKey: block.key, itemKey: null, field }, field, FIELD_LABELS[field], {
                    multiline: field === 'body',
                    help: field === 'body'
                        ? 'Deze tekst pas je hier aan. Dubbele sterretjes maken **vet**, een lege regel begint een nieuwe alinea, een link schrijf je als [tekst](https://adres).'
                        : block.type === 'facts' ? 'Staat niet op de pagina; schermlezers lezen hem voor.' : null,
                }));
            } else if (fields.includes(field)) {
                texts.push(errorsUnder(block.key, field));
            }
        }

        const ref = (field) => ({ blockKey: block.key, itemKey: null, field });
        const parts = [
            h('header', { class: 'editor-block-head' },
                typeIcon(block.type),
                h('div', {},
                    h('h2', { class: 'editor-block-head__title' }, app.typeLabel(block.type)),
                    h('p', { class: 'editor-block-head__text' }, type?.description ?? ''))),
            actions(block, type),
            source(type),
            texts.flat().length ? section(null, texts) : null,
            fields.includes('image_path') ? section('Foto', photo({ blockKey: block.key, itemKey: null }, block.image, 'image')) : null,
        ];

        if (fields.includes('button_label')) {
            parts.push(section('Knop',
                input(ref('button_label'), 'button_label', 'Tekst op de knop', { maxlength: '100' }),
                fields.includes('button_url')
                    ? input(ref('button_url'), 'button_url', 'Waar gaat de knop heen?', { list: 'editor-links', url: true, help: 'Kies een pagina uit de lijst of plak een adres. Laat beide leeg om geen knop te tonen.' })
                    : null));
        }

        parts.push(items(block, type), placeholders());

        return parts;
    }

    /* The list of blocks ------------------------------------------------------------------------ */

    function showLine(y, rect, active = true) {
        overviewLine.hidden = y === null || !active;

        if (!overviewLine.hidden) {
            const base = scroller.getBoundingClientRect();
            overviewLine.style.setProperty('--y', `${(y - base.top + scroller.scrollTop) / 16}rem`);
            overviewLine.style.setProperty('--x', `${(rect.left - base.left) / 16}rem`);
            overviewLine.style.setProperty('--w', `${rect.width / 16}rem`);
        }
    }

    function overviewPanel() {
        const blocks = app.store.blocks;
        const [min, max] = moveRange(blocks);
        const list = h('ol', { class: 'editor-outline' }, blocks.map((block, index) => {
            const name = app.typeLabel(block.type);
            const summary = app.summary(block);
            const handle = isHero(block)
                ? h('span', { class: 'editor-outline__lock' }, icon('lock'))
                : button({ label: `${name} verslepen`, iconName: 'grip-vertical', iconOnly: true, variant: 'quiet small', class: 'editor-handle', tabindex: '-1' });

            if (!isHero(block)) {
                draggable(handle, {
                    document,
                    items: () => [...list.children],
                    from: () => app.store.blocks.findIndex((other) => other.key === block.key),
                    line: showLine,
                    scroller,
                    onDrop: (from, to) => app.moveBlock(block.key, to),
                });
            }

            const current = app.selected?.blockKey === block.key;

            return h('li', { class: ['editor-outline__item', current ? 'editor-outline__item--current' : '', block.visible ? '' : 'editor-outline__item--hidden'].join(' ') },
                handle,
                h('button', {
                    type: 'button',
                    class: 'editor-outline__select',
                    'data-focus-id': `outline-${block.key}`,
                    'aria-current': current ? 'true' : null,
                    onClick: () => {
                        app.select(block.key, null, { keepTab: true });
                        app.canvas.reveal(block.key);
                    },
                    onDblclick: () => showTab('block'),
                },
                typeIcon(block.type),
                h('span', { class: 'editor-outline__text' },
                    h('span', { class: 'editor-outline__name' }, name),
                    h('span', { class: 'editor-outline__summary' }, summary),
                    block.visible ? null : h('span', { class: 'panel-badge panel-badge--warning' }, 'Verborgen'),
                    app.errorsFor(block.key).length ? h('span', { class: 'panel-badge panel-badge--warning' }, 'Vraagt aandacht') : null)),
                isHero(block) ? null : h('span', { class: 'editor-outline__move' },
                    action(`outline-up-${block.key}`, `${name} omhoog`, 'arrow-up', () => app.moveBlock(block.key, index - 1), { iconOnly: true, variant: 'quiet small', disabled: index <= min }),
                    action(`outline-down-${block.key}`, `${name} omlaag`, 'arrow-down', () => app.moveBlock(block.key, index + 1), { iconOnly: true, variant: 'quiet small', disabled: index >= max })));
        }));

        return [list, action('outline-add', 'Blok toevoegen', 'plus', () => app.openInserter()), overviewLine];
    }

    /* Drawing ----------------------------------------------------------------------------------- */

    function refresh() {
        const panel = panels[tab];
        const active = root.contains(document.activeElement) ? document.activeElement : null;
        const focusId = active?.dataset.focusId;
        const caret = active && 'selectionStart' in active ? [active.selectionStart, active.selectionEnd] : null;
        const top = scroller.scrollTop;
        panel.replaceChildren(...(tab === 'block' ? blockPanel() : overviewPanel()).flat().filter(Boolean));
        scroller.scrollTop = top;

        if (focusId) {
            let again = panel.querySelector(`[data-focus-id="${window.CSS.escape(focusId)}"]`);

            // The button may have disappeared or been switched off, for example at the end of a list.
            if (!again || again.disabled) {
                const opposite = focusId.includes('up') ? focusId.replace('up', 'down') : focusId.replace('down', 'up');
                again = panel.querySelector(`[data-focus-id="${window.CSS.escape(opposite)}"]:not([disabled])`)
                    ?? panel.querySelector('[data-focus-id]:not([disabled])');
            }

            again?.focus({ preventScroll: true });

            if (again && caret && caret[0] !== null) {
                try {
                    again.setSelectionRange(...caret);
                } catch {
                    // Not a text field.
                }
            }
        }
    }

    /** Takes over text typed in the page, without building the panel anew. */
    function syncValues() {
        root.querySelectorAll('[data-bind]').forEach((control) => {
            const [blockKey, path] = control.dataset.bind.split('|');
            const parts = path.split('.');
            const owner = target(app.store.blocks, parts[0] === 'items' ? { blockKey, itemKey: parts[1] } : { blockKey });

            if (control !== document.activeElement && owner) {
                control.value = owner[parts.at(-1)] ?? '';
            }
        });
    }

    return {
        refresh,
        syncValues,
        showTab,
        setOpen,
        get tab() {
            return tab;
        },
        openItem(key) {
            openItem = key;
        },
        /** Opens the settings and puts the cursor on a field. */
        open(path = null) {
            setOpen(true);
            showTab('block');
            const control = path && app.selected
                ? panels.block.querySelector(`[data-bind="${window.CSS.escape(`${app.selected.blockKey}|${path}`)}"]`)
                : panels.block.querySelector('button:not([disabled]), input, textarea, a');
            control?.focus();
        },
    };
}
