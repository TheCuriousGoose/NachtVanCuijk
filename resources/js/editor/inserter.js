/* "Blok toevoegen": the types that fit on this page, with a search field. */
import { canAdd } from './model.js';
import { h, typeIcon } from './ui.js';

export function createInserter(app, dialog) {
    const search = dialog.querySelector('[data-inserter-search]');
    const list = dialog.querySelector('[data-inserter-list]');
    const empty = dialog.querySelector('[data-inserter-empty]');
    let index = null;
    let chosen = false;
    let opener = null;

    const available = () => app.config.types.filter((type) => canAdd(app.store.blocks, type));

    function draw() {
        const term = search.value.trim().toLowerCase();
        const types = available().filter((type) => `${type.label} ${type.description}`.toLowerCase().includes(term));
        list.replaceChildren(...types.map((type) => h('li', {},
            h('button', {
                type: 'button',
                class: 'editor-type',
                'data-type': type.type,
                onClick: () => {
                    chosen = true;
                    dialog.close();
                    app.insert(type, index);
                },
            },
            typeIcon(type.type),
            h('span', { class: 'editor-type__text' },
                h('span', { class: 'editor-type__name' }, type.label),
                h('span', { class: 'editor-type__description' }, type.description))))));
        empty.hidden = types.length > 0;
    }

    search.addEventListener('input', draw);
    search.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            list.querySelector('button')?.click();
        }
    });
    list.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const buttons = [...list.querySelectorAll('button')];
            const at = buttons.indexOf(document.activeElement) + (event.key === 'ArrowDown' ? 1 : -1);
            buttons[Math.max(0, Math.min(buttons.length - 1, at))]?.focus();
        }
    });
    dialog.addEventListener('close', () => {
        if (!chosen && opener?.isConnected) {
            opener.focus();
        }
    });

    return {
        /** at: the place in the page; without it the block goes under the selected one. */
        open(at = null) {
            opener = document.activeElement;
            chosen = false;
            const selected = app.store.blocks.findIndex((block) => block.key === app.selected?.blockKey);
            index = at ?? (selected === -1 ? app.store.blocks.length : selected + 1);
            search.value = '';
            draw();
            dialog.showModal();
            search.focus();
        },
    };
}
