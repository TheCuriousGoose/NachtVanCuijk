/* Small helpers for the screen around the page: building elements, icons, messages and dialogs. */

/** h('button', { class: 'x', onClick: fn, 'aria-label': 'y' }, child, 'text') */
export function h(tag, attributes = {}, ...children) {
    const document = attributes.document ?? window.document;
    const element = document.createElement(tag);

    for (const [name, value] of Object.entries(attributes)) {
        if (name === 'document' || value === null || value === undefined || value === false) {
            continue;
        }

        if (name.startsWith('on')) {
            element.addEventListener(name.slice(2).toLowerCase(), value);
        } else if (name === 'value') {
            element.value = value;
        } else if (name === 'checked') {
            element.checked = true;
        } else {
            element.setAttribute(name, value === true ? '' : value);
        }
    }

    element.append(...children.flat(9).filter((child) => child !== null && child !== undefined && child !== false));

    return element;
}

/** Icons are drawn by the server once and copied from there. */
export function icon(name, document = window.document) {
    const template = window.document.querySelector(`template[data-editor-icon="${name}"]`)
        ?? window.document.querySelector('template[data-editor-icon="layout-list"]');
    const drawing = template?.content.firstElementChild;

    return drawing ? document.importNode(drawing, true) : document.createTextNode('');
}

export const TYPE_ICONS = {
    hero: 'panel-top',
    facts: 'star',
    'text-image': 'image',
    steps: 'list-ordered',
    competitions: 'gamepad-2',
    photos: 'images',
    places: 'armchair',
    'call-to-action': 'megaphone',
    columns: 'columns-3',
    sponsors: 'heart-handshake',
    timeline: 'history',
    'contact-form': 'mail',
    'signup-form': 'clipboard-pen',
    'confirmation-summary': 'clipboard-check',
    'competition-form': 'trophy',
    'long-text': 'file-text',
};

export const typeIcon = (type, document) => icon(TYPE_ICONS[type] ?? 'layout-list', document);

/** A button with an icon; with only an icon it gets a name and a tooltip. */
export function button({ label, iconName = null, iconOnly = false, variant = 'secondary small', document = window.document, ...attributes }) {
    const classes = ['button', ...variant.split(' ').filter(Boolean).map((part) => `button--${part}`)];

    return h('button', {
        document,
        type: 'button',
        ...attributes,
        class: [...classes, iconOnly ? 'editor-icon-button' : '', attributes.class ?? ''].join(' ').trim(),
        'aria-label': iconOnly ? label : attributes['aria-label'],
        title: iconOnly ? label : attributes.title,
    }, iconName ? icon(iconName, document) : null, iconOnly ? null : h('span', { document }, label));
}

export function announce(message) {
    const region = document.querySelector('[data-editor-live]');
    region.textContent = '';
    // A short pause, so that the same message twice is read twice.
    setTimeout(() => {
        region.textContent = message;
    }, 60);
}

export function toast(message, { action = null, tone = 'info', duration = 8000 } = {}) {
    const region = document.querySelector('[data-editor-toasts]');
    region.textContent = '';
    const element = h('div', { class: `editor-toast editor-toast--${tone}` }, h('span', { class: 'editor-toast__text' }, message));
    const close = () => element.remove();

    if (action) {
        element.append(button({
            label: action.label,
            variant: 'quiet small',
            class: 'editor-toast__action',
            onClick: () => {
                close();
                action.run();
            },
        }));
    }

    element.append(button({ label: 'Melding sluiten', iconName: 'x', iconOnly: true, variant: 'quiet small', class: 'editor-toast__close', onClick: close }));
    region.append(element);

    if (duration) {
        let timer = setTimeout(close, duration);
        element.addEventListener('focusin', () => clearTimeout(timer));
        element.addEventListener('pointerenter', () => clearTimeout(timer));
        element.addEventListener('pointerleave', () => {
            timer = setTimeout(close, duration);
        });
    }
}

/** A message that stays until its cause is gone. One per name. */
export function banner(name, content) {
    const region = document.querySelector('[data-editor-banners]');
    region.querySelector(`[data-banner="${name}"]`)?.remove();

    if (!content) {
        return;
    }

    const { message, tone = 'info', actions = [], details = null } = content;
    region.append(h('div', { class: `editor-banner editor-banner--${tone}`, 'data-banner': name, role: tone === 'error' ? 'alert' : 'status' },
        icon(tone === 'info' ? 'info' : 'triangle-alert'),
        h('div', { class: 'editor-banner__body' }, h('p', { class: 'editor-banner__text' }, message), details),
        actions.length
            ? h('div', { class: 'editor-banner__actions' }, actions.map((action) => (action.href
                ? h('a', { class: 'button button--secondary button--small', href: action.href, target: action.target ?? null }, action.label)
                : button({ label: action.label, onClick: action.run }))))
            : null));
}

/** Asks a question and resolves to true when the person goes ahead. */
export function confirm({ title, text, label, danger = false, cancel = 'Annuleren' }) {
    const dialog = document.querySelector('[data-editor-confirm]');
    dialog.querySelector('[data-confirm-title]').textContent = title;
    dialog.querySelector('[data-confirm-text]').textContent = text;
    const yes = dialog.querySelector('[data-confirm-yes]');
    yes.textContent = label;
    yes.classList.toggle('button--danger', danger);
    dialog.querySelector('[data-confirm-no]').textContent = cancel;
    dialog.returnValue = '';
    dialog.showModal();

    return new Promise((resolve) => {
        dialog.addEventListener('close', () => resolve(dialog.returnValue === 'yes'), { once: true });
    });
}
