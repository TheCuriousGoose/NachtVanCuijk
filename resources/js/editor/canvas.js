/*
 * The page in the iframe: the real public page, made editable. It fills the texts from the blocks,
 * replaces blocks with freshly rendered ones without disturbing the one being typed in, and draws
 * the outlines and buttons on top.
 */
import { request, isLoggedOut } from './api.js';
import { draggable } from './drag.js';
import { fromDom, isSupported, plainFromDom, plainToDom, toDom } from './markdown.js';
import { findBlock, isFixed, isHero, moveRange, reference, setField, target } from './model.js';
import * as rich from './richtext.js';
import { announce, button, h, icon } from './ui.js';

const esc = (value) => window.CSS.escape(value);

const HINTS = {
    title: 'Typ hier een titel',
    body: 'Typ hier een tekst',
    button_label: 'Tekst op de knop',
    link_label: 'Tekst van de link',
};

const TYPE_HINTS = {
    'facts.items.title': 'Getal of woord',
    'facts.items.body': 'Uitleg',
    'steps.items.title': 'Naam van de stap',
    'steps.items.body': 'Uitleg bij de stap',
    'columns.items.title': 'Kop',
    'call-to-action.items.title': 'Titel bij veel aanmeldingen',
    'call-to-action.items.body': 'Tekst bij veel aanmeldingen',
};

const LIMITS = { title: 255, button_label: 100, link_label: 100 };

export const ITEM_WORDS = { facts: 'weetje', steps: 'stap', photos: 'foto', columns: 'kolom', 'call-to-action': 'tekst' };

export function createCanvas(app, frame) {
    const memory = new WeakMap();
    // What each editable field shows, to know when it has to be filled again.
    const shown = new WeakMap();
    const rendered = new Map();
    const stale = new Map();
    let doc = null;
    let win = null;
    let container = null;
    let overlay = null;
    let line = null;
    let editing = null;
    let hover = null;
    let item = null;
    let renderTimer = null;
    let sequence = 0;
    let dragging = false;
    let pending = false;
    let ready = false;
    let selectedAtPress = null;

    const tokens = app.config.placeholders.map((placeholder) => placeholder.token);
    const values = new Map(app.config.placeholders.map((placeholder) => [placeholder.token, placeholder.value]));
    const tokenValue = (token) => values.get(token) ?? token;
    const options = { tokens, tokenValue, memory };

    const blockElement = (key) => container?.querySelector(`[data-editor-block="${esc(key)}"]`) ?? null;
    const blockElements = () => app.store.blocks.map((block) => blockElement(block.key)).filter(Boolean);
    const itemElement = (key) => (key ? container?.querySelector(`[data-editor-item="${esc(key)}"]`) : null);
    const fieldElement = (blockKey, path) => blockElement(blockKey)?.querySelector(`[data-editor-field="${esc(path)}"]`)
        ?? (blockElement(blockKey)?.getAttribute('data-editor-field') === path ? blockElement(blockKey) : null);
    const fieldsIn = (element) => [
        ...(element.hasAttribute('data-editor-field') ? [element] : []),
        ...element.querySelectorAll('[data-editor-field]'),
    ];
    const keyOf = (element) => element?.closest('[data-editor-block]')?.getAttribute('data-editor-block') ?? null;
    const refOf = (field) => reference(keyOf(field), field.getAttribute('data-editor-field'));
    const valueOf = (ref) => target(app.store.blocks, ref)?.[ref.field] ?? '';
    const read = (field) => (field.getAttribute('data-editor-format') === 'rich' ? fromDom(field, memory) : plainFromDom(field));

    /* Filling the fields ---------------------------------------------------------------------- */

    function hint(block, ref) {
        const scoped = ref.itemKey === null ? null : TYPE_HINTS[`${block.type}.items.${ref.field}`];

        return scoped ?? HINTS[ref.field] ?? 'Typ hier';
    }

    function fill(field) {
        const ref = refOf(field);
        const block = findBlock(app.store.blocks, ref.blockKey);

        if (!block) {
            return;
        }

        const value = String(valueOf(ref));
        const isRich = field.getAttribute('data-editor-format') === 'rich';

        if (shown.get(field) === value) {
            return;
        }

        const label = `${hint(block, ref).replace('Typ hier een ', '').replace(/^./, (c) => c.toUpperCase())} (${app.typeLabel(block.type)})`;
        field.setAttribute('aria-label', label);

        // Formatting this editor does not know is changed as source in the sidebar.
        if (isRich && !isSupported(value)) {
            field.setAttribute('data-editor-source', '');
            field.removeAttribute('contenteditable');
            field.setAttribute('tabindex', '0');
            shown.set(field, value);

            return;
        }

        field.removeAttribute('data-editor-source');
        field.setAttribute('contenteditable', 'true');
        field.setAttribute('role', 'textbox');
        field.setAttribute('tabindex', '0');
        field.setAttribute('spellcheck', 'true');
        field.setAttribute('aria-multiline', isRich ? 'true' : 'false');
        // The server may know better, such as the title the site shows while this one is empty.
        if (!field.hasAttribute('data-editor-hint')) {
            field.setAttribute('data-editor-hint', hint(block, ref));
        }

        if (isRich) {
            toDom(value, field, options);
        } else {
            plainToDom(value, field, options);
        }

        shown.set(field, value);
        markEmpty(field, value);
    }

    const markEmpty = (field, value) => field.toggleAttribute('data-editor-empty', value === '');

    /* Keeps links and forms of the page from doing anything, also from the keyboard. */
    function tame(element) {
        element.querySelectorAll('a[href], button, input, select, textarea, label, summary').forEach((control) => {
            if (!control.closest('[data-editor-field]') && !control.matches('[data-editor-field]')) {
                control.setAttribute('tabindex', '-1');
            }
        });
    }

    function decorate(element, block, index, total) {
        element.setAttribute('tabindex', '0');
        element.setAttribute('role', 'group');
        element.setAttribute('aria-label', `Blok ${app.typeLabel(block.type)}, ${index + 1} van ${total}${block.visible ? '' : ', verborgen'}. Enter voor de knoppen.`);
        element.toggleAttribute('data-editor-hidden', !block.visible);
        element.toggleAttribute('data-editor-selected', app.selected?.blockKey === block.key);
        const errors = app.errorsFor(block.key);
        element.toggleAttribute('data-editor-invalid', errors.length > 0);
        element.querySelectorAll('.editor-add-photo').forEach((place) => {
            place.setAttribute('tabindex', '0');
            place.setAttribute('role', 'button');
        });
        element.querySelectorAll('[data-editor-field], [data-editor-image]').forEach((part) => {
            const path = part.getAttribute('data-editor-field') ?? part.getAttribute('data-editor-image');
            part.toggleAttribute('data-editor-error', errors.some((error) => error.path === path || error.path === `${path}.path`));
        });
    }

    function refresh() {
        const blocks = app.store.blocks;
        blocks.forEach((block, index) => {
            const element = blockElement(block.key);

            if (element) {
                fieldsIn(element).forEach(fill);
                tame(element);
                decorate(element, block, index, blocks.length);
            }
        });
        draw();
    }

    /* Rendered blocks ------------------------------------------------------------------------- */

    function build(block, html) {
        const template = doc.createElement('template');
        template.innerHTML = (html ?? '').trim();
        const roots = [...template.content.children].filter((child) => !/^(SCRIPT|STYLE|LINK)$/.test(child.nodeName));
        let element = roots.length === 1 ? roots[0] : null;

        if (roots.length > 1) {
            element = doc.createElement('div');
            element.append(...template.content.childNodes);
        }

        if (!element) {
            element = doc.createElement('div');
            element.className = 'editor-placeholder';
            const source = app.type(block.type)?.source;
            element.append(
                h('p', { document: doc, class: 'editor-placeholder__title' }, app.typeLabel(block.type)),
                h('p', { document: doc, class: 'editor-placeholder__text' }, source?.text
                    ? `Nu niets te zien op de website. ${source.text}`
                    : 'Dit blok is nu leeg en daarom niet te zien op de website.'),
            );
        }

        element.setAttribute('data-editor-block', block.key);

        return element;
    }

    /** Puts the block elements in the order of the blocks and removes those that are gone. */
    function order() {
        const keys = new Set(app.store.blocks.map((block) => block.key));
        container.querySelectorAll('[data-editor-block]').forEach((element) => {
            if (!keys.has(element.getAttribute('data-editor-block'))) {
                element.remove();
            }
        });
        let previous = null;
        blockElements().forEach((element) => {
            if (previous) {
                if (previous.nextElementSibling !== element) {
                    previous.after(element);
                }
            } else {
                const first = container.querySelector('[data-editor-block]');

                if (first !== element) {
                    first.before(element);
                }
            }

            previous = element;
        });
        drawEmpty();
    }

    function drawEmpty() {
        container.querySelector('.editor-empty')?.remove();

        if (app.store.blocks.length === 0) {
            container.append(h('div', { document: doc, class: 'editor-empty' },
                h('p', { document: doc }, 'Deze pagina is nog leeg.'),
                button({ document: doc, label: 'Voeg je eerste blok toe', iconName: 'plus', variant: 'secondary', class: 'editor-empty__button', onClick: () => app.openInserter(0) })));
        }
    }

    function swap(block, html) {
        const old = blockElement(block.key);
        const fresh = build(block, html);

        if (old) {
            old.replaceWith(fresh);
        } else {
            container.append(fresh);
        }

        rendered.set(block.key, html);
    }

    /** Whether someone has the cursor in this block right now, also while choosing a link or a date. */
    function typingIn(key) {
        if (!editing || keyOf(editing) !== key) {
            return false;
        }

        return app.holding || (doc.hasFocus() && (editing.contains(doc.activeElement) || Boolean(doc.activeElement?.closest('.editor-textbar'))));
    }

    function apply(html) {
        const focus = captureFocus();

        for (const block of app.store.blocks) {
            const next = html[block.key] ?? '';
            const element = blockElement(block.key);

            if (element && typingIn(block.key)) {
                stale.set(block.key, next);
            } else if (!element || rendered.get(block.key) !== next) {
                if (editing && keyOf(editing) === block.key) {
                    editing = null;
                }

                swap(block, next);
                stale.delete(block.key);
            }
        }

        order();
        refresh();
        restoreFocus(focus);
    }

    async function renderNow() {
        const mine = ++sequence;
        const response = await request('POST', app.config.urls.render, { blocks: app.store.blocks });

        if (mine !== sequence) {
            return;
        }

        if (response.ok) {
            pending = false;
            apply(response.data.html);
            app.canvasUpdated();
        } else if (isLoggedOut(response.status)) {
            app.saver.loggedOutNow();
        } else if (response.status === 0) {
            pending = true;
        }
    }

    function render(delay = 120) {
        clearTimeout(renderTimer);
        renderTimer = setTimeout(renderNow, delay);
    }

    /* Focus ------------------------------------------------------------------------------------ */

    function offsetIn(field) {
        const range = rich.selectionIn(field);

        if (!range) {
            return null;
        }

        const before = range.cloneRange();
        before.selectNodeContents(field);
        before.setEnd(range.endContainer, range.endOffset);

        return before.toString().length;
    }

    function captureFocus() {
        const active = doc.activeElement;

        if (!active || active === doc.body || !doc.hasFocus()) {
            return null;
        }

        if (overlay.contains(active)) {
            return null; // draw() keeps the overlay's own focus.
        }

        const key = keyOf(active);

        if (!key) {
            return null;
        }

        const field = active.closest('[data-editor-field]');

        return field ? { key, path: field.getAttribute('data-editor-field'), offset: offsetIn(field) } : { key };
    }

    function restoreFocus(focus) {
        if (!focus) {
            return;
        }

        const element = focus.path ? fieldElement(focus.key, focus.path) : blockElement(focus.key);

        if (!element || element.contains(doc.activeElement)) {
            return;
        }

        element.focus({ preventScroll: true });

        if (focus.offset !== null && focus.offset !== undefined) {
            setCaret(element, focus.offset);
        }
    }

    function setCaret(field, offset) {
        const walker = doc.createTreeWalker(field, 4 /* text */);
        let left = offset;

        for (let node = walker.nextNode(); node; node = walker.nextNode()) {
            if (left <= node.length) {
                const chip = node.parentElement.closest('[data-editor-token]');
                const range = doc.createRange();

                if (chip) {
                    range.setStartAfter(chip);
                } else {
                    range.setStart(node, left);
                }

                range.collapse(true);
                doc.getSelection().removeAllRanges();
                doc.getSelection().addRange(range);

                return;
            }

            left -= node.length;
        }

        rich.caretToEnd(field);
    }

    function focusBlock(key, { scroll = true } = {}) {
        const element = blockElement(key);

        if (!element) {
            return;
        }

        element.focus({ preventScroll: true });

        if (scroll) {
            reveal(element);
        }
    }

    function focusField(key, path) {
        const field = fieldElement(key, path);

        if (!field) {
            return false;
        }

        field.focus({ preventScroll: true });

        if (field.isContentEditable) {
            rich.caretToEnd(field);
        }

        reveal(field);

        return true;
    }

    function reveal(element) {
        const box = element.getBoundingClientRect();

        if (box.top < 80 || box.top > win.innerHeight - 120) {
            win.scrollTo({ top: Math.max(0, box.top + win.scrollY - 96), behavior: win.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
        }
    }

    /* The buttons drawn over the page ---------------------------------------------------------- */

    function box(element) {
        const rect = element.getBoundingClientRect();

        return { top: rect.top + win.scrollY, left: rect.left + win.scrollX, width: rect.width, height: rect.height };
    }

    function layer(name, anchor, place, ...children) {
        const element = h('div', { document: doc, class: `editor-layer ${name}` }, ...children);
        element.editorAnchor = anchor;
        element.editorPlace = place;
        overlay.append(element);

        return element;
    }

    function position() {
        if (!overlay) {
            return;
        }

        const width = doc.documentElement.clientWidth;

        for (const element of overlay.children) {
            if (!element.editorAnchor?.isConnected) {
                continue;
            }

            const at = element.editorPlace(box(element.editorAnchor), element);
            const left = Math.max(4, Math.min(at.left, width - element.offsetWidth - 4));
            element.style.setProperty('--x', `${left / 16}rem`);
            element.style.setProperty('--y', `${Math.max(4, at.top) / 16}rem`);

            if (at.width !== undefined) {
                element.style.setProperty('--w', `${at.width / 16}rem`);
            }
        }
    }

    const tool = (id, label, iconName, onClick, extra = {}) => button({
        document: doc, label, iconName, iconOnly: true, variant: 'quiet small', class: 'editor-tool', 'data-overlay-id': id, onClick, ...extra,
    });

    function blockToolbar(block, element) {
        const blocks = app.store.blocks;
        const index = blocks.indexOf(block);
        const type = app.type(block.type);
        const [min, max] = moveRange(blocks);
        const locked = isHero(block) || isFixed(block, type);
        const parts = [h('span', { document: doc, class: 'editor-toolbar__name' }, app.typeLabel(block.type))];

        if (isHero(block)) {
            parts.push(h('span', { document: doc, class: 'editor-toolbar__note' }, icon('lock', doc), 'Staat altijd bovenaan'));

            if (!app.config.heroFixed) {
                parts.push(tool('delete', 'Verwijderen', 'trash-2', () => app.removeBlock(block.key)));
            }
        } else {
            const handle = tool('drag', 'Slepen om te verplaatsen', 'grip-vertical', () => {});
            handle.classList.add('editor-tool--handle');
            handle.setAttribute('tabindex', '-1');
            draggable(handle, {
                document: doc,
                items: blockElements,
                from: () => app.store.blocks.findIndex((other) => other.key === block.key),
                line: showLine,
                onDrop: (from, to) => app.moveBlock(block.key, to),
            });
            handle.addEventListener('pointerdown', () => {
                dragging = true;
                win.addEventListener('pointerup', () => {
                    dragging = false;
                    setTimeout(draw, 0);
                }, { once: true, capture: true });
            });
            parts.push(
                handle,
                tool('up', 'Omhoog', 'arrow-up', () => app.moveBlock(block.key, index - 1), { disabled: index <= min }),
                tool('down', 'Omlaag', 'arrow-down', () => app.moveBlock(block.key, index + 1), { disabled: index >= max }),
            );
        }

        if (!locked) {
            parts.push(tool('hide', block.visible ? 'Verbergen' : 'Weer tonen', block.visible ? 'eye-off' : 'eye', () => app.toggleBlock(block.key)));

            if (app.canAdd(block.type)) {
                parts.push(tool('duplicate', 'Dupliceren', 'copy', () => app.duplicateBlock(block.key)));
            }

            parts.push(tool('delete', 'Verwijderen', 'trash-2', () => app.removeBlock(block.key)));
        } else if (!isHero(block)) {
            parts.push(h('span', { document: doc, class: 'editor-toolbar__note' }, icon('lock', doc), 'Hoort vast bij deze pagina'));
        }

        parts.push(tool('settings', 'Instellingen van dit blok', 'sliders-horizontal', () => app.openSettings()));

        const toolbar = layer('editor-toolbar', element, (at, self) => {
            const above = at.top - self.offsetHeight - 6;

            // Without room above, or with the header lying there, it sits just inside the block.
            return { top: above < 72 || above < win.scrollY + 4 ? Math.max(at.top, win.scrollY) + 8 : above, left: at.left + 8 };
        }, ...parts);
        toolbar.setAttribute('role', 'toolbar');
        toolbar.setAttribute('aria-label', `Blok ${app.typeLabel(block.type)}`);
    }

    function inserters(element, index) {
        const make = (at, id, anchorTop) => layer('editor-insert', element, (rect, self) => ({
            top: (anchorTop ? rect.top : rect.top + rect.height) - self.offsetHeight / 2,
            left: rect.left + rect.width / 2 - self.offsetWidth / 2,
        }), button({
            document: doc, label: anchorTop ? 'Blok hierboven toevoegen' : 'Blok hieronder toevoegen', iconName: 'plus', iconOnly: true,
            variant: 'small', class: 'editor-insert__button', 'data-overlay-id': id, onClick: () => app.openInserter(at),
        }));

        if (!(index === 0 && isHero(app.store.blocks[0]))) {
            make(index, `insert-before-${index}`, true);
        }

        make(index + 1, `insert-after-${index}`, false);
    }

    function itemBar(block, type, key) {
        const element = itemElement(key);
        const index = block.items.findIndex((other) => other.key === key);

        if (!element || index === -1) {
            return;
        }

        const word = ITEM_WORDS[block.type] ?? 'onderdeel';
        const parts = [
            tool('item-earlier', `Deze ${word} eerder zetten`, 'arrow-up', () => app.moveItem(block.key, key, index - 1), { disabled: index === 0 }),
            tool('item-later', `Deze ${word} later zetten`, 'arrow-down', () => app.moveItem(block.key, key, index + 1), { disabled: index === block.items.length - 1 }),
            tool('item-remove', `Deze ${word} verwijderen`, 'trash-2', () => app.removeItem(block.key, key)),
        ];
        layer('editor-itembar', element, (at, self) => ({ top: at.top + 4, left: at.left + at.width - self.offsetWidth - 4 }), ...parts);
    }

    function photoButtons(block, element) {
        element.querySelectorAll('[data-editor-image]').forEach((image) => {
            const ref = reference(block.key, image.getAttribute('data-editor-image'));

            if (image.classList.contains('editor-add-photo') || (ref.itemKey !== null && ref.itemKey !== item)) {
                return;
            }

            const has = Boolean(target(app.store.blocks, ref)?.image?.path);
            layer('editor-photo', image, (at, self) => ({
                // Bottom right of the photo, so it does not cover the words that often lie over it.
                top: Math.min(at.top + at.height, win.scrollY + win.innerHeight) - self.offsetHeight - 10,
                left: at.left + at.width - self.offsetWidth - 10,
            }), button({
                document: doc, label: has ? 'Foto vervangen' : 'Foto kiezen', iconName: 'image-plus', variant: 'small',
                'data-overlay-id': `photo-${image.getAttribute('data-editor-image')}`, onClick: () => app.pickPhoto(ref),
            }));
        });
    }

    function footer(block, element) {
        const type = app.type(block.type);
        const parts = [];
        const hasImage = type?.fields.includes('image_path') && !element.querySelector('[data-editor-image="image"]');


        if (hasImage) {
            parts.push(button({ document: doc, label: block.image ? 'Foto vervangen' : 'Foto toevoegen', iconName: 'image-plus', 'data-overlay-id': 'block-photo', onClick: () => app.pickPhoto({ blockKey: block.key, itemKey: null }) }));
        }

        if (type?.itemFields.length && block.items.length < type.maxItems && block.type !== 'call-to-action') {
            const word = ITEM_WORDS[block.type] ?? 'onderdeel';
            parts.push(button({
                document: doc,
                label: block.type === 'photos' ? "Foto's toevoegen" : `${word.replace(/^./, (c) => c.toUpperCase())} toevoegen`,
                iconName: block.type === 'photos' ? 'image-plus' : 'plus',
                'data-overlay-id': 'add-item',
                onClick: () => (block.type === 'photos' ? app.pickPhotos(block.key) : app.addItem(block.key)),
            }));
        }

        if (type?.source) {
            parts.push(button({ document: doc, label: 'Waar komt deze inhoud vandaan?', iconName: 'info', 'data-overlay-id': 'source', onClick: () => app.openSettings() }));
        }

        if (parts.length) {
            layer('editor-footer', element, (at, self) => ({
                // Inside the block, so it never covers the next one's text.
                top: Math.min(at.top + at.height, win.scrollY + win.innerHeight) - self.offsetHeight - 14,
                left: at.left + 12,
            }), ...parts);
        }
    }

    function textBar(field) {
        const ref = refOf(field);
        const block = findBlock(app.store.blocks, ref.blockKey);

        if (!block) {
            return;
        }

        const isRich = field.getAttribute('data-editor-format') === 'rich';
        const takesTokens = !['button_label', 'link_label'].includes(ref.field) || tokens.length > 0;
        const parts = [];
        let saved = null;
        const keep = () => {
            saved = rich.selectionIn(field)?.cloneRange() ?? saved;
        };
        const press = (event) => event.preventDefault();

        if (isRich) {
            parts.push(
                tool('bold', 'Vet (Ctrl+B)', 'bold', () => rich.format(field, 'bold'), { onMousedown: press }),
                tool('link', 'Link (Ctrl+K)', 'link', () => openLink(field), { onMousedown: press }),
            );

            // Only a long text has room for subheadings and new lists.
            if (block.type === 'long-text') {
                parts.push(
                    tool('heading', 'Tussenkop', 'heading', () => rich.toggleHeading(field), { onMousedown: press }),
                    tool('list', 'Lijstje', 'list', () => rich.toggleList(field), { onMousedown: press }),
                );
            }
        }

        if (takesTokens) {
            const select = h('select', {
                document: doc,
                class: 'editor-textbar__select',
                'aria-label': 'Invoegen: datum, tijd of locatie van deze editie',
                'data-overlay-id': 'token',
                onPointerdown: keep,
                onFocus: keep,
                onChange: (event) => {
                    const token = event.target.value;
                    event.target.value = '';

                    if (token) {
                        rich.restoreSelection(field, saved);
                        rich.insertToken(field, token, tokenValue);
                    }
                },
            },
            h('option', { document: doc, value: '' }, 'Invoegen…'),
            app.config.placeholders.map((placeholder) => h('option', { document: doc, value: placeholder.token }, `${placeholderName(placeholder)}: ${placeholder.value}`)));
            parts.push(select);
        }

        const bar = layer('editor-textbar', field, (at, self) => {
            const above = at.top - self.offsetHeight - 8;
            const below = at.top + at.height + 8;

            const hits = (element, top) => {
                const rect = box(element);

                return top < rect.top + rect.height && top + self.offsetHeight > rect.top
                    && at.left < rect.left + rect.width && at.left + self.offsetWidth > rect.left;
            };
            // Never over the block's own buttons, and rather not over another text such as the title above a body.
            const covers = (top) => fieldsIn(field.closest('[data-editor-block]') ?? field).some((other) => other !== field && hits(other, top));
            const toolbar = overlay.querySelector('.editor-toolbar');

            if (above < win.scrollY + 4 || (toolbar && hits(toolbar, above))) {
                if (below + self.offsetHeight <= win.scrollY + win.innerHeight) {
                    return { top: below, left: at.left };
                }

                // A long text reaches past the screen: the buttons stay in view, under those of the block.
                let stuck = win.scrollY + 8;

                if (toolbar && hits(toolbar, stuck)) {
                    stuck = box(toolbar).top + box(toolbar).height + 6;
                }

                return { top: Math.min(Math.max(stuck, above), below), left: at.left };
            }

            return { top: covers(above) && !covers(below) ? below : above, left: at.left };
        }, ...parts);
        bar.setAttribute('role', 'toolbar');
        bar.setAttribute('aria-label', 'Tekst opmaken');
    }

    async function openLink(field) {
        const range = rich.selectionIn(field)?.cloneRange() ?? null;
        const existing = rich.linkAt(field, range);
        app.holding = true;
        const result = await app.askLink(existing?.getAttribute('href') ?? '', Boolean(existing));
        app.holding = false;

        if (!field.isConnected) {
            return;
        }

        if (result?.action === 'save') {
            rich.setLink(field, range, result.url);
        } else if (result?.action === 'remove') {
            rich.removeLink(field, range);
        } else {
            rich.restoreSelection(field, range);
        }
    }

    /** Draws everything on top of the page anew, keeping the focus on the same button. */
    function draw() {
        if (!overlay || dragging) {
            return;
        }

        const focused = overlay.contains(doc.activeElement) ? doc.activeElement.getAttribute('data-overlay-id') : null;

        // An open list of placeholders must not be thrown away.
        if (focused === 'token') {
            position();

            return;
        }

        overlay.querySelectorAll('.editor-layer').forEach((element) => element.remove());
        const blocks = app.store.blocks;

        blocks.forEach((block) => {
            const element = blockElement(block.key);

            if (element && !block.visible) {
                layer('editor-badge', element, (at, self) => ({ top: at.top + 12, left: at.left + at.width - self.offsetWidth - 12 }),
                    icon('eye-off', doc), h('span', { document: doc }, 'Verborgen: niet op de website'));
            }
        });

        const selected = app.selected ? findBlock(blocks, app.selected.blockKey) : null;
        const element = selected ? blockElement(selected.key) : null;
        const anchorKey = hover && findBlock(blocks, hover) ? hover : selected?.key;
        const anchor = anchorKey ? blockElement(anchorKey) : null;

        if (anchor) {
            inserters(anchor, blocks.findIndex((block) => block.key === anchorKey));
        }

        if (element) {
            footer(selected, element);
            photoButtons(selected, element);

            if (item && app.type(selected.type)?.itemFields.length && selected.type !== 'call-to-action') {
                itemBar(selected, app.type(selected.type), item);
            }

            blockToolbar(selected, element);
        }

        if (editing?.isConnected) {
            textBar(editing);
        }

        position();

        if (focused) {
            const again = overlay.querySelector(`[data-overlay-id="${esc(focused)}"]`);

            if (again && !again.disabled) {
                again.focus({ preventScroll: true });
            } else {
                blockElement(app.selected?.blockKey)?.focus({ preventScroll: true });
            }
        }
    }

    function showLine(y, rect, active = true) {
        if (y === null || !active) {
            line.hidden = true;

            return;
        }

        line.hidden = false;
        line.style.setProperty('--y', `${(y + win.scrollY) / 16}rem`);
        line.style.setProperty('--x', `${rect.left / 16}rem`);
        line.style.setProperty('--w', `${rect.width / 16}rem`);
    }

    /* Events in the page ------------------------------------------------------------------------ */

    function endEditing() {
        if (!editing) {
            return;
        }

        const key = keyOf(editing);
        editing = null;
        app.store.breakMerge();

        if (key && stale.has(key)) {
            const block = findBlock(app.store.blocks, key);

            if (block) {
                swap(block, stale.get(key));
            }

            stale.delete(key);
            order();
            refresh();
        }
    }

    function onInput(event) {
        const field = event.target.closest?.('[data-editor-field]');

        if (!field || field.hasAttribute('data-editor-source')) {
            return;
        }

        const ref = refOf(field);
        const value = read(field);
        shown.set(field, value);
        markEmpty(field, value);
        app.change((blocks) => setField(blocks, ref, value), {
            merge: `${ref.blockKey}.${field.getAttribute('data-editor-field')}`,
            focus: { blockKey: ref.blockKey, path: field.getAttribute('data-editor-field') },
            render: false,
            typing: true,
        });
        position();
    }

    function onBeforeInput(event) {
        const field = event.target.closest?.('[data-editor-field]');

        if (event.inputType === 'historyUndo' || event.inputType === 'historyRedo') {
            event.preventDefault();
            app[event.inputType === 'historyUndo' ? 'undo' : 'redo']();

            return;
        }

        if (!field) {
            return;
        }

        const isRich = field.getAttribute('data-editor-format') === 'rich';

        if (event.inputType === 'insertFromDrop' || (!isRich && /^(insertParagraph|insertLineBreak|format)/.test(event.inputType))) {
            event.preventDefault();

            return;
        }

        const limit = isRich ? null : LIMITS[refOf(field).field];

        if (limit && event.inputType === 'insertText' && read(field).length >= limit && rich.selectionIn(field)?.collapsed) {
            event.preventDefault();
            announce(`Hier passen hooguit ${limit} tekens.`);
        }
    }

    function onKeydown(event) {
        if (app.shortcut(event)) {
            return;
        }

        const active = doc.activeElement;
        const field = active?.closest?.('[data-editor-field]');
        const inOverlay = overlay.contains(active);
        const onBlock = active?.hasAttribute?.('data-editor-block') && !active.isContentEditable;

        if (event.key === 'Escape') {
            event.preventDefault();

            if (field || inOverlay) {
                focusBlock(app.selected?.blockKey, { scroll: false });
            } else {
                app.select(null);
                active?.blur();
            }
        } else if (field && field.isContentEditable) {
            const command = event.ctrlKey || event.metaKey ? event.key.toLowerCase() : null;
            const isRich = field.getAttribute('data-editor-format') === 'rich';

            if (command === 'b' || command === 'i') {
                event.preventDefault();

                if (isRich) {
                    rich.format(field, command === 'b' ? 'bold' : 'italic');
                }
            } else if (command === 'k') {
                event.preventDefault();

                if (isRich) {
                    openLink(field);
                }
            } else if (command === 'u') {
                event.preventDefault();
            } else if (event.key === 'Enter' && !isRich) {
                event.preventDefault();
                focusBlock(keyOf(field), { scroll: false });
            } else if (event.key === 'Enter' && event.shiftKey) {
                event.preventDefault();
                doc.execCommand('insertLineBreak');
            } else if (event.key === ' ' && field.closest('button')) {
                // A button would be pressed instead of getting a space.
                event.preventDefault();
                doc.execCommand('insertText', false, ' ');
            }
        } else if (field && event.key === 'Enter') {
            event.preventDefault();
            app.openSettings({ path: field.getAttribute('data-editor-field') });
        } else if (active?.classList.contains('editor-add-photo') && (event.key === 'Enter' || event.key === ' ')) {
            event.preventDefault();
            app.pickPhoto(reference(keyOf(active), active.getAttribute('data-editor-image')));
        } else if (onBlock && (event.key === 'Enter' || event.key === ' ')) {
            event.preventDefault();
            app.select(keyOf(active));
            draw();
            overlay.querySelector('.editor-toolbar button:not([disabled]):not([tabindex="-1"])')?.focus();
        } else if ((onBlock || inOverlay) && (event.key === 'Delete' || event.key === 'Backspace') && active.nodeName !== 'SELECT') {
            event.preventDefault();

            if (app.selected) {
                app.removeBlock(app.selected.blockKey);
            }
        }
    }

    function onClick(event) {
        if (overlay.contains(event.target)) {
            return;
        }

        if (event.target.closest('a, button, label, input, summary, select')) {
            event.preventDefault();
        }

        const blockEl = event.target.closest('[data-editor-block]');

        if (!blockEl) {
            if (!event.target.closest('.editor-empty')) {
                app.select(null);
            }

            return;
        }

        const key = blockEl.getAttribute('data-editor-block');
        const itemKey = event.target.closest('[data-editor-item]')?.getAttribute('data-editor-item') ?? null;
        // A photo can lie behind other layers, such as the words over the opening photo.
        const image = event.target.closest('[data-editor-field]')
            ? null
            : doc.elementsFromPoint(event.clientX, event.clientY).find((element) => element.hasAttribute('data-editor-image') && blockEl.contains(element)) ?? null;
        // A photo opens the file chooser on the second click, when its block was selected already.
        const already = selectedAtPress === key;
        app.select(key, itemKey);

        if (event.target.closest('[data-editor-source]')) {
            app.openSettings({ path: event.target.closest('[data-editor-field]').getAttribute('data-editor-field') });
        } else if (image && (already || image.classList.contains('editor-add-photo'))) {
            app.pickPhoto(reference(key, image.getAttribute('data-editor-image')));
        }
    }

    function dropTarget(event) {
        const element = event.target.nodeType === 1 ? event.target : event.target.parentElement;
        const blockEl = element?.closest('[data-editor-block]');

        if (!blockEl) {
            return null;
        }

        const key = blockEl.getAttribute('data-editor-block');
        const block = findBlock(app.store.blocks, key);
        const image = element.closest('[data-editor-image]');

        if (image) {
            return { element: image, ref: reference(key, image.getAttribute('data-editor-image')) };
        }

        if (block?.type === 'photos') {
            return { element: blockEl, photos: key };
        }

        // Anywhere on a block with one photo of its own, such as behind the words of the hero.
        return app.type(block?.type)?.fields.includes('image_path')
            ? { element: blockEl.querySelector('[data-editor-image="image"]') ?? blockEl, ref: { blockKey: key, itemKey: null } }
            : null;
    }

    let dropped = null;
    const markDrop = (element) => {
        dropped?.removeAttribute('data-editor-drop');
        dropped = element;
        dropped?.setAttribute('data-editor-drop', '');
    };

    function onDragOver(event) {
        event.preventDefault();

        if (![...event.dataTransfer.types].includes('Files')) {
            event.dataTransfer.dropEffect = 'none';

            return;
        }

        const found = dropTarget(event);
        event.dataTransfer.dropEffect = found ? 'copy' : 'none';
        markDrop(found?.element ?? null);
    }

    function onDrop(event) {
        event.preventDefault();
        const found = dropTarget(event);
        markDrop(null);
        const files = [...event.dataTransfer.files];

        if (!found || !files.length) {
            return;
        }

        if (found.photos) {
            app.uploadPhotos(found.photos, files);
        } else {
            app.uploadPhoto(found.ref, files[0]);
        }
    }

    function listen() {
        // A press beside the texts selects the block; the browser would put the cursor in a text nearby.
        doc.addEventListener('mousedown', (event) => {
            const block = event.target.closest?.('[data-editor-block]');
            // Remembered before the focus below selects the block.
            selectedAtPress = app.selected?.blockKey ?? null;

            if (block && !overlay.contains(event.target) && !event.target.closest('[data-editor-field], .editor-add-photo')) {
                event.preventDefault();
                block.focus({ preventScroll: true });
            }
        }, true);
        doc.addEventListener('click', onClick, true);
        doc.addEventListener('submit', (event) => event.preventDefault(), true);
        doc.addEventListener('auxclick', (event) => event.preventDefault(), true);
        doc.addEventListener('input', onInput);
        doc.addEventListener('beforeinput', onBeforeInput);
        doc.addEventListener('keydown', onKeydown);
        doc.addEventListener('dragstart', (event) => event.preventDefault());
        doc.addEventListener('dragover', onDragOver);
        doc.addEventListener('dragleave', (event) => {
            if (!event.relatedTarget) {
                markDrop(null);
            }
        });
        doc.addEventListener('drop', onDrop);

        for (const type of ['copy', 'cut']) {
            doc.addEventListener(type, (event) => {
                const field = event.target.nodeType === 1
                    ? event.target.closest('[data-editor-field]')
                    : event.target.parentElement?.closest('[data-editor-field]');
                const text = field?.isContentEditable ? rich.selectedText(field) : null;

                if (text === null) {
                    return;
                }

                event.preventDefault();
                event.clipboardData.setData('text/plain', text);

                if (type === 'cut') {
                    doc.execCommand('delete');
                }
            });
        }

        doc.addEventListener('paste', (event) => {
            const field = doc.activeElement?.closest?.('[data-editor-field]');

            if (!field?.isContentEditable) {
                return;
            }

            event.preventDefault();
            app.store.breakMerge();
            rich.insertPlain(field, event.clipboardData.getData('text/plain'), {
                tokens, tokenValue, rich: field.getAttribute('data-editor-format') === 'rich',
            });
            app.store.breakMerge();
        });

        doc.addEventListener('focusin', (event) => {
            if (overlay.contains(event.target)) {
                return;
            }

            const key = keyOf(event.target);

            if (!key) {
                return;
            }

            const field = event.target.closest('[data-editor-field]');
            const itemKey = event.target.closest('[data-editor-item]')?.getAttribute('data-editor-item') ?? null;

            if (editing && editing !== field) {
                endEditing();
            }

            app.select(key, itemKey);

            if (field?.isContentEditable && field.isConnected && editing !== field) {
                editing = field;
                doc.execCommand('defaultParagraphSeparator', false, 'p');
                draw();
            }
        });

        doc.addEventListener('focusout', () => {
            setTimeout(() => {
                if (!editing || app.holding || (doc.hasFocus() && overlay.contains(doc.activeElement))) {
                    return;
                }

                if (!doc.hasFocus() || !editing.contains(doc.activeElement)) {
                    endEditing();
                    draw();
                }
            }, 0);
        });

        doc.addEventListener('pointermove', (event) => {
            if (dragging || event.pointerType === 'touch' || overlay.contains(event.target)) {
                return;
            }

            const key = keyOf(event.target);
            const over = event.target.closest?.('[data-editor-item]')?.getAttribute('data-editor-item') ?? null;
            const selectedItem = over && key === app.selected?.blockKey && !editing ? over : item;

            if ((key && key !== hover) || selectedItem !== item) {
                hover = key ?? hover;
                item = selectedItem;
                draw();
            }
        });
        doc.documentElement.addEventListener('pointerleave', () => {
            hover = null;
            draw();
        });

        win.addEventListener('resize', position);
        win.addEventListener('scroll', () => {
            // The buttons that stick to the screen edge follow the scrolling.
            position();
        }, { passive: true });
        doc.addEventListener('load', position, true);
        new win.ResizeObserver(() => position()).observe(doc.body);
        doc.fonts?.ready.then(position);
    }

    function load(url) {
        return new Promise((resolve, reject) => {
            frame.addEventListener('load', () => {
                doc = frame.contentDocument;
                win = frame.contentWindow;
                const first = doc?.querySelector('[data-editor-block]');
                container = first?.parentElement ?? doc?.querySelector('main');

                if (!container) {
                    reject(new Error('page'));

                    return;
                }

                // Header, footer and skip link are not part of editing.
                doc.querySelectorAll('header, footer, nav, .public-layout__skip, .public-nav, .public-footer').forEach((part) => {
                    if (!part.closest('[data-editor-block]') && !part.contains(container)) {
                        part.inert = true;
                    }
                });
                doc.documentElement.setAttribute('data-editor', '');
                overlay = h('div', { document: doc, class: 'editor-overlay' });
                line = h('div', { document: doc, class: 'editor-dropline' });
                line.hidden = true;
                overlay.append(line);
                doc.body.append(overlay);
                listen();
                ready = true;
                refresh();
                drawEmpty();

                // The server's page and the blocks differ, for example after getting work back.
                const keys = [...container.querySelectorAll('[data-editor-block]')].map((element) => element.getAttribute('data-editor-block'));

                if (keys.join() !== app.store.blocks.map((block) => block.key).join()) {
                    render(0);
                }

                resolve();
            }, { once: true });
            frame.src = url;
        });
    }

    window.addEventListener('online', () => pending && render(0));

    return {
        load,
        render,
        get ready() {
            return ready;
        },
        get document() {
            return doc;
        },
        /** Shows structural changes at once; the rendered blocks follow. */
        sync() {
            if (!ready) {
                return;
            }

            const focus = captureFocus();

            if (editing && !findBlock(app.store.blocks, keyOf(editing))) {
                editing = null;
            }

            order();
            refresh();
            restoreFocus(focus);
        },
        /** After undo, redo and publishing: stop editing, so that everything may be replaced. */
        release() {
            editing = null;
            stale.clear();
            doc?.activeElement?.closest?.('[data-editor-field]')?.blur();
        },
        forget() {
            rendered.clear();
        },
        draw,
        refresh,
        focusBlock,
        focusField,
        hasField: (key, path) => Boolean(fieldElement(key, path) && !fieldElement(key, path).hasAttribute('data-editor-source')),
        select(itemKey) {
            item = itemKey ?? null;

            if (!ready) {
                return;
            }

            if (editing && keyOf(editing) !== app.selected?.blockKey) {
                endEditing();
            }

            container.querySelectorAll('[data-editor-block]').forEach((element) => {
                element.toggleAttribute('data-editor-selected', element.getAttribute('data-editor-block') === app.selected?.blockKey);
            });
            draw();
        },
        focusOverlay(id) {
            overlay?.querySelector(`[data-overlay-id="${esc(id)}"]`)?.focus({ preventScroll: true });
        },
        reveal(key) {
            const element = blockElement(key);

            if (element) {
                reveal(element);
            }
        },
        progress(ref, message) {
            const path = ref.itemKey ? `items.${ref.itemKey}.image` : 'image';
            const element = blockElement(ref.blockKey)?.querySelector(`[data-editor-image="${esc(path)}"]`) ?? blockElement(ref.blockKey);

            if (!element) {
                return () => {};
            }

            const note = layer('editor-progress', element, (at, self) => ({ top: at.top + at.height / 2 - self.offsetHeight / 2, left: at.left + at.width / 2 - self.offsetWidth / 2 }),
                h('span', { document: doc, role: 'status' }, message));
            note.classList.remove('editor-layer');
            position();

            return () => note.remove();
        },
    };
}

/** "de prijs van de frietkar" becomes "Prijs van de frietkar". */
export function placeholderName(placeholder) {
    const label = (placeholder.label ?? placeholder.token).replace(/^(de|het) /, '');

    return label.replace(/^./, (letter) => letter.toUpperCase());
}
