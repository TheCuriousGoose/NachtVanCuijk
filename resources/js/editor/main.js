/*
 * The visual page editor. This file joins the parts: the blocks with their history (model), saving
 * the draft (saver), the page itself (canvas), the panel beside it (sidebar) and the top bar.
 */
import { isLoggedOut, request } from './api.js';
import { createCanvas, ITEM_WORDS } from './canvas.js';
import { createInserter } from './inserter.js';
import {
    canAdd, createBlock, createItem, createStore, duplicateBlock, findBlock, findItem, imagePaths, insertBlock,
    isFixed, isHero, moveBlock, moveItem, removeBlock, removeItem, target,
} from './model.js';
import { createPhotos } from './photos.js';
import { createSaver } from './saver.js';
import { createSidebar } from './sidebar.js';
import { isSafeUrl, tidyUrl } from './richtext.js';
import { announce, banner, confirm, h, toast } from './ui.js';

const $ = (selector) => document.querySelector(selector);

function start(config) {
    const store = createStore(config.blocks);
    const state = $('[data-editor-state]');
    const stage = $('[data-editor-stage]');
    const frame = $('[data-editor-iframe]');
    const sidebarRoot = $('[data-editor-sidebar]');
    const linkDialog = $('[data-editor-link]');
    const page = document.body.dataset.editorKey;
    let errors = [];
    let pendingFocus = null;
    // The photos on the website. The server holds those that leave the page until the next publish.
    let livePhotos = config.hasDraft ? [] : imagePaths(config.blocks);
    let busy = false;
    let leaving = false;
    let width = window.innerWidth < 768 ? 'phone' : 'desktop';

    const app = {
        config,
        store,
        selected: null,
        holding: false,
        uploading: 0,

        type: (name) => config.types.find((type) => type.type === name) ?? null,
        typeLabel: (name) => app.type(name)?.label ?? name,
        canAdd: (name) => canAdd(store.blocks, app.type(name)),
        errorsFor: (blockKey) => errors.filter((error) => error.blockKey === blockKey),

        /** One line that tells blocks of the same kind apart. */
        summary(block) {
            const plain = (text) => config.placeholders
                .reduce((result, placeholder) => result.replaceAll(placeholder.token, placeholder.value), text)
                .replace(/\[([^\]]*)\]\([^)]*\)/g, '$1')
                .replace(/\*\*|__|\\/g, '')
                .replace(/\s+/g, ' ')
                .trim();

            if (block.type === 'photos') {
                const count = `${block.items.length} ${block.items.length === 1 ? 'foto' : "foto's"}`;

                return block.title ? `${plain(block.title)} (${count})` : count;
            }

            const text = block.title || block.items.map((item) => item.title).filter(Boolean).join(', ') || block.body || '';

            return text ? plain(text).slice(0, 80) : (app.type(block.type)?.source ? '' : 'Nog niets ingevuld');
        },

        /* Every change to the blocks goes through here. */
        change(mutate, { merge = null, focus = null, render = true, sidebar: redraw = true, typing = false } = {}) {
            if (busy || !store.change(mutate, { merge, focus })) {
                return false;
            }

            forgetErrors(merge);
            app.saver.schedule();

            if (!typing) {
                app.canvas.sync();
            }

            if (render) {
                app.canvas.render(typing ? 500 : 60);
            }

            updated(redraw);

            return true;
        },

        select(blockKey, itemKey = null, { keepTab = false } = {}) {
            const next = blockKey && findBlock(store.blocks, blockKey) ? { blockKey, itemKey } : null;
            const same = next?.blockKey === app.selected?.blockKey && next?.itemKey === app.selected?.itemKey;
            const other = next?.blockKey !== app.selected?.blockKey;
            app.selected = next;

            if (same) {
                return;
            }

            app.canvas.select(itemKey ?? (other ? null : app.selected?.itemKey));

            if (itemKey) {
                app.sidebar.openItem(itemKey);
            }

            if (!keepTab && next && app.sidebar.tab !== 'block') {
                app.sidebar.showTab('block');
            } else {
                app.sidebar.refresh();
            }

            sidebarRoot.querySelector('[data-sheet-name]').textContent = next ? app.typeLabel(findBlock(store.blocks, next.blockKey).type) : '';
        },

        /* Blocks ------------------------------------------------------------------------------- */

        openInserter(at = null) {
            app.inserter.open(at);
        },

        insert(type, index) {
            const block = createBlock(type, config.heroTitle);
            pendingFocus = { blockKey: block.key };
            app.change((blocks) => insertBlock(blocks, block, index));
            app.select(block.key);
            announce(`Blok ${type.label} toegevoegd op plaats ${store.blocks.findIndex((other) => other.key === block.key) + 1} van ${store.blocks.length}.`);
        },

        moveBlock(key, to) {
            if (!app.change((blocks) => moveBlock(blocks, key, to))) {
                return;
            }

            const at = store.blocks.findIndex((block) => block.key === key);
            announce(`Blok ${app.typeLabel(store.blocks[at].type)} staat nu op plaats ${at + 1} van ${store.blocks.length}.`);
            app.canvas.reveal(key);
        },

        toggleBlock(key) {
            const block = findBlock(store.blocks, key);

            if (!block || isHero(block) || isFixed(block, app.type(block.type))) {
                return;
            }

            app.change((blocks) => {
                const next = findBlock(blocks, key);
                next.visible = !next.visible;
            });
            announce(findBlock(store.blocks, key).visible ? 'Blok is weer zichtbaar.' : 'Blok verborgen.');
        },

        duplicateBlock(key) {
            const block = findBlock(store.blocks, key);

            if (!block || isHero(block) || isFixed(block, app.type(block.type)) || !app.canAdd(block.type)) {
                return;
            }

            let clone = null;
            app.change((blocks) => {
                clone = duplicateBlock(blocks, key);
            });
            app.select(clone.key);
            app.canvas.reveal(clone.key);
            announce(`Kopie van blok ${app.typeLabel(clone.type)} staat eronder.`);
        },

        removeBlock(key) {
            const block = findBlock(store.blocks, key);

            if (!block) {
                return;
            }

            if ((isHero(block) && config.heroFixed) || isFixed(block, app.type(block.type))) {
                announce('Dit blok hoort vast bij deze pagina en kan niet weg.');

                return;
            }

            const index = store.blocks.findIndex((other) => other.key === key);
            const fromSidebar = sidebarRoot.contains(document.activeElement);
            app.change((blocks) => removeBlock(blocks, key));
            const neighbour = store.blocks[Math.min(index, store.blocks.length - 1)];

            // The focus moves to the block that took its place.
            if (neighbour) {
                app.select(neighbour.key, null, { keepTab: true });

                if (!fromSidebar) {
                    app.canvas.focusBlock(neighbour.key, { scroll: false });
                }
            } else {
                app.select(null);
            }

            toast(`Blok "${app.typeLabel(block.type)}" verwijderd.`, { action: { label: 'Ongedaan maken', run: () => app.undo() } });
        },

        /* Items -------------------------------------------------------------------------------- */

        addItem(blockKey) {
            const item = createItem();
            const block = findBlock(store.blocks, blockKey);

            if (!block || block.items.length >= app.type(block.type).maxItems) {
                return;
            }

            pendingFocus = { blockKey, itemKey: item.key };
            app.sidebar.openItem(item.key);
            app.change((blocks) => findBlock(blocks, blockKey).items.push(item));
            app.select(blockKey, item.key, { keepTab: true });
            announce(`${ITEM_WORDS[block.type] ?? 'Onderdeel'} toegevoegd.`);
        },

        moveItem(blockKey, itemKey, to) {
            if (app.change((blocks) => moveItem(findBlock(blocks, blockKey), itemKey, to))) {
                const items = findBlock(store.blocks, blockKey).items;
                announce(`Verplaatst naar plaats ${items.findIndex((item) => item.key === itemKey) + 1} van ${items.length}.`);
            }
        },

        removeItem(blockKey, itemKey) {
            const block = findBlock(store.blocks, blockKey);

            if (!findItem(block, itemKey)) {
                return;
            }

            app.change((blocks) => removeItem(findBlock(blocks, blockKey), itemKey));
            app.select(blockKey, null, { keepTab: true });
            const word = ITEM_WORDS[block.type] ?? 'onderdeel';
            toast(`${word.replace(/^./, (letter) => letter.toUpperCase())} verwijderd.`, { action: { label: 'Ongedaan maken', run: () => app.undo() } });
        },

        /* Photos ------------------------------------------------------------------------------- */

        pickPhoto: (ref) => app.photos.pick(ref),
        pickPhotos: (blockKey) => app.photos.pickMany(blockKey),
        uploadPhoto: (ref, file) => app.photos.replace(ref, file),
        uploadPhotos: (blockKey, files) => app.photos.add(blockKey, files),

        setPhoto(ref, image) {
            const block = findBlock(store.blocks, ref.blockKey);

            // A photo in a photo block without its picture is nothing.
            if (image === null && block?.type === 'photos' && ref.itemKey) {
                app.removeItem(ref.blockKey, ref.itemKey);

                return;
            }

            app.change((blocks) => {
                const owner = target(blocks, ref);

                if (owner) {
                    owner.image = image;
                }
            });

            if (image === null) {
                toast('Foto weggehaald.', { action: { label: 'Ongedaan maken', run: () => app.undo() } });
            }
        },

        /* History ------------------------------------------------------------------------------ */

        undo: () => history('undo', 'Ongedaan gemaakt.', 'Er is niets om ongedaan te maken.'),
        redo: () => history('redo', 'Opnieuw uitgevoerd.', 'Er is niets om opnieuw te doen.'),

        shortcut(event) {
            if (!(event.ctrlKey || event.metaKey) || event.altKey) {
                return false;
            }

            const key = event.key.toLowerCase();

            if (key === 'z' || key === 'y') {
                event.preventDefault();

                if (key === 'y' || event.shiftKey) {
                    app.redo();
                } else {
                    app.undo();
                }

                return true;
            }

            if (key === 's') {
                event.preventDefault();
                app.saver.retry().then((ok) => ok && toast(`Concept opgeslagen. ${config.isActive ? 'Nog niet op de website' : 'Nog niet bij de editie'}: daarvoor is "${publishWord}".`, { duration: 4000 }));

                return true;
            }

            return false;
        },

        openSettings({ path = null } = {}) {
            app.sidebar.open(path);
        },

        askLink(current, exists) {
            const input = linkDialog.querySelector('[data-link-url]');
            const error = linkDialog.querySelector('[data-link-error]');
            input.value = current;
            error.hidden = true;
            input.removeAttribute('aria-invalid');
            linkDialog.querySelector('[data-link-remove]').hidden = !exists;
            linkDialog.returnValue = '';
            linkDialog.showModal();
            input.focus();
            input.select();

            return new Promise((resolve) => {
                linkDialog.addEventListener('close', () => {
                    const action = linkDialog.returnValue;
                    resolve(action === 'save' ? { action, url: tidyUrl(input.value) } : action === 'remove' ? { action } : null);
                }, { once: true });
            });
        },

        canvasUpdated() {
            if (pendingFocus) {
                const { blockKey, itemKey } = pendingFocus;
                pendingFocus = null;
                const block = findBlock(store.blocks, blockKey);
                const type = block ? app.type(block.type) : null;
                const paths = itemKey
                    ? [`items.${itemKey}.title`, `items.${itemKey}.body`]
                    : ['title', 'body', ...(block?.items[0] ? [`items.${block.items[0].key}.title`] : [])].filter((path) => path.includes('.') || type?.fields.includes(path));

                if (!paths.some((path) => app.canvas.focusField(blockKey, path))) {
                    app.canvas.focusBlock(blockKey);
                }
            }

            if (!(sidebarRoot.contains(document.activeElement) && /^(INPUT|TEXTAREA)$/.test(document.activeElement.nodeName))) {
                app.sidebar.refresh();
            }
        },
    };

    function updated(redraw = true) {
        $('[data-editor-undo]').disabled = !store.canUndo;
        $('[data-editor-redo]').disabled = !store.canRedo;

        if (redraw) {
            app.sidebar.refresh();
        } else if (app.sidebar.tab === 'block') {
            app.sidebar.syncValues();
        }
    }

    function history(direction, done, nothing) {
        if (busy) {
            return;
        }

        const inCanvas = document.activeElement === frame;
        const entry = store[direction]();

        if (!entry) {
            announce(nothing);

            return;
        }

        app.canvas.release();

        if (app.selected && !findBlock(store.blocks, app.selected.blockKey)) {
            app.select(null);
        }

        errors = [];
        showErrors();
        app.saver.schedule();
        app.canvas.sync();
        app.canvas.render(60);
        updated();
        announce(done);

        if (inCanvas && entry.focus && findBlock(store.blocks, entry.focus.blockKey)) {
            app.canvas.focusField(entry.focus.blockKey, entry.focus.path);
        }
    }

    /* Messages from the server about particular fields ----------------------------------------- */

    function forgetErrors(path) {
        if (path && errors.some((error) => `${error.blockKey}.${error.path}` === path)) {
            errors = errors.filter((error) => `${error.blockKey}.${error.path}` !== path);
            showErrors();
            app.canvas.refresh();
        }
    }

    function readErrors(data) {
        return Object.entries(data?.errors ?? {}).map(([key, messages]) => {
            const block = store.blocks.find((other) => key === other.key || key.startsWith(`${other.key}.`));

            return { blockKey: block?.key ?? null, path: block ? key.slice(block.key.length + 1) : key, message: [].concat(messages)[0] };
        });
    }

    function showErrors(title = 'Er moet eerst nog iets worden aangepast.') {
        if (!errors.length) {
            banner('errors', null);

            return;
        }

        const list = h('ul', { class: 'editor-banner__list' }, errors.map((error) => {
            const block = error.blockKey ? findBlock(store.blocks, error.blockKey) : null;

            if (!block) {
                return h('li', {}, error.message);
            }

            const at = store.blocks.indexOf(block) + 1;

            return h('li', {}, h('button', { type: 'button', class: 'editor-banner__link', onClick: () => goTo(error) },
                `${app.typeLabel(block.type)} (blok ${at}): ${error.message}`));
        }));
        banner('errors', { message: title, tone: 'error', details: list });
    }

    function goTo(error) {
        const block = findBlock(store.blocks, error.blockKey);

        if (!block) {
            return;
        }

        const parts = error.path.split('.');
        const itemKey = parts[0] === 'items' && findItem(block, parts[1]) ? parts[1] : null;
        app.select(block.key, itemKey);
        app.canvas.reveal(block.key);

        if (!app.canvas.focusField(block.key, error.path)) {
            app.openSettings({ path: error.path });
        }
    }

    function invalid(data) {
        if (data === null) {
            if (errors.length) {
                errors = [];
                showErrors();
                app.canvas.refresh();
                app.sidebar.refresh();
            }

            return;
        }

        errors = readErrors(data);

        if (!errors.length) {
            errors = [{ blockKey: null, path: '', message: data.message ?? 'De server weigert deze wijziging.' }];
        }

        showErrors('Niet opgeslagen. Pas dit eerst aan:');
        app.canvas.refresh();

        if (!sidebarRoot.contains(document.activeElement)) {
            app.sidebar.refresh();
        }
    }

    /* Saving, publishing, discarding ------------------------------------------------------------ */

    const drafted = () => (config.isActive ? 'Concept opgeslagen, nog niet op de website' : 'Alleen als concept bewaard');
    const publishWord = config.isActive ? 'Op de website zetten' : 'Opslaan voor deze editie';

    const STATES = {
        clean: () => (app.saver.hasDraft ? drafted() : (config.isActive ? 'Gelijk aan de website' : 'Opgeslagen voor deze editie')),
        pending: () => 'Wijzigingen…',
        saving: () => 'Opslaan…',
        saved: () => drafted(),
        offline: () => 'Geen verbinding: nog niet opgeslagen',
        error: () => 'Opslaan lukt niet, we proberen het opnieuw',
        invalid: () => 'Niet opgeslagen: zie de melding',
        conflict: () => 'Niet opgeslagen: zie de melding',
        loggedout: () => 'Uitgelogd: nog niet opgeslagen',
    };

    function status(name) {
        state.textContent = STATES[name]();
        state.dataset.state = name;
        document.querySelectorAll('[data-editor-discard]').forEach((control) => {
            control.disabled = !app.saver.hasDraft && !app.saver.dirty;
        });
    }

    function conflict(data) {
        const live = data.reason === 'live';
        banner('conflict', {
            tone: 'error',
            message: data.message ?? (live
                ? 'De website is aangepast nadat je aan dit concept begon.'
                : 'Iemand anders heeft deze pagina intussen aangepast.'),
            details: h('p', { class: 'editor-banner__text' }, live
                ? 'Je wijzigingen zijn niet opgeslagen. Gooi het concept weg om verder te gaan met de nieuwe versie; kopieer eerst wat je wilt bewaren.'
                : 'Je laatste wijzigingen zijn niet opgeslagen en staan alleen nog op dit scherm. Kopieer wat je wilt bewaren en laad daarna de nieuwste versie.'),
            actions: [
                live
                    ? { label: 'Concept weggooien', run: () => discard() }
                    : {
                        label: 'Nieuwste versie laden',
                        run: async () => {
                            if (await confirm({ title: 'Nieuwste versie laden?', text: 'Wat je na de laatste keer opslaan hebt veranderd, gaat verloren.', label: 'Laden', danger: true })) {
                                leaving = true;
                                app.saver.forget();
                                window.location.reload();
                            }
                        },
                    },
            ],
        });
    }

    function loggedOut(out) {
        banner('login', out ? {
            tone: 'error',
            message: 'Je bent uitgelogd. Je werk staat nog op dit scherm. Log in een nieuw tabblad in en kom hier terug.',
            actions: [
                { label: 'Inloggen in nieuw tabblad', href: document.body.dataset.editorLogin, target: '_blank' },
                { label: 'Opnieuw proberen', run: () => app.saver.retry().then((ok) => !ok && toast('Nog niet ingelogd.', { tone: 'error' })) },
            ],
        } : null);
    }

    function setBusy(value, message = '') {
        busy = value;
        stage.inert = value;
        sidebarRoot.inert = value;
        $('[data-editor-publish]').disabled = value;
        document.body.toggleAttribute('data-editor-busy', value);

        if (message) {
            state.textContent = message;
        }
    }

    async function publish() {
        if (busy) {
            return;
        }

        if (app.uploading) {
            toast('Wacht even tot de foto is geüpload.');

            return;
        }

        if (app.saver.conflict) {
            toast('Los eerst de melding bovenaan op.', { tone: 'error' });

            return;
        }

        const focused = document.activeElement;
        setBusy(true, 'Bezig met bijwerken…');
        const flushed = await app.saver.flush() || await app.saver.retry();

        if (!flushed) {
            setBusy(false);
            status(app.saver.status);
            toast(`${config.isActive ? 'Niet op de website gezet' : 'Niet opgeslagen'}: je werk kon eerst niet worden bewaard.`, { tone: 'error' });

            return;
        }

        if (!app.saver.hasDraft) {
            setBusy(false);
            status('clean');
            toast('Er is niets veranderd.');

            return;
        }

        const response = await request('POST', config.urls.publish, { revision: app.saver.revision });
        setBusy(false);
        focused?.focus?.();

        if (response.ok) {
            errors = [];
            showErrors();
            banner('draft', null);
            app.canvas.release();
            store.published(response.data.blocks, livePhotos);
            livePhotos = imagePaths(response.data.blocks);
            app.saver.adopt(response.data.blocks, response.data.revision, false);
            app.selected = app.selected && findBlock(store.blocks, app.selected.blockKey) ? app.selected : null;
            app.canvas.forget();
            app.canvas.sync();
            app.canvas.render(0);
            updated();
            status('clean');
            toast(response.data.message ?? (config.isActive ? 'De wijzigingen staan op de website.' : 'Opgeslagen voor deze editie.'), { tone: 'success' });

            return;
        }

        status('saved');

        if (response.status === 422) {
            errors = readErrors(response.data);

            if (!errors.length) {
                errors = [{ blockKey: null, path: '', message: response.data.message ?? 'Niet alles is ingevuld.' }];
            }

            showErrors(`${config.isActive ? 'Nog niet op de website gezet' : 'Nog niet opgeslagen'}. Pas dit eerst aan:`);
            app.canvas.refresh();
            app.sidebar.refresh();
            const first = errors.find((error) => error.blockKey);

            if (first) {
                goTo(first);
            }
        } else if (response.status === 409) {
            app.saver.block(response.data);
        } else if (isLoggedOut(response.status)) {
            app.saver.loggedOutNow();
        } else {
            toast('Dat is niet gelukt. Je concept is bewaard; probeer het zo nog eens.', { tone: 'error' });
        }
    }

    async function discard() {
        if (busy) {
            return;
        }

        const sure = await confirm({
            title: 'Concept weggooien?',
            text: `Alle wijzigingen sinds de laatste keer "${publishWord}" verdwijnen. Dit kan niet ongedaan worden gemaakt.`,
            label: 'Weggooien',
            danger: true,
        });

        if (!sure) {
            return;
        }

        setBusy(true, 'Concept weggooien…');
        await app.saver.flush();
        const response = await request('DELETE', config.urls.draft, { revision: app.saver.revision });
        setBusy(false);

        if (response.ok) {
            errors = [];
            showErrors();
            banner('draft', null);
            banner('conflict', null);
            app.canvas.release();
            app.select(null);
            store.reset(response.data.blocks);
            livePhotos = imagePaths(response.data.blocks);
            app.saver.adopt(response.data.blocks, response.data.revision, false);
            app.canvas.forget();
            app.canvas.sync();
            app.canvas.render(0);
            updated();
            status('clean');
            toast('Concept weggegooid. Je ziet weer de website.');
        } else if (response.status === 409) {
            app.saver.block(response.data);
        } else if (isLoggedOut(response.status)) {
            app.saver.loggedOutNow();
        } else {
            status(app.saver.status);
            toast('Weggooien is niet gelukt. Probeer het zo nog eens.', { tone: 'error' });
        }
    }

    /* The top bar ------------------------------------------------------------------------------- */

    function fit() {
        const available = stage.clientWidth;
        // A computer screen is drawn at least 60rem wide and made smaller to fit.
        const scale = width === 'desktop' && window.innerWidth >= 768 ? Math.min(1, available / 960) : 1;
        stage.style.setProperty('--editor-scale', String(scale));
        stage.dataset.width = width;
        document.querySelectorAll('[data-editor-width]').forEach((control) => {
            control.setAttribute('aria-pressed', String(control.dataset.editorWidth === width));
        });
    }

    async function leave(url) {
        if (!(await app.saver.flush())) {
            const sure = await confirm({ title: 'Toch weggaan?', text: 'Niet alles is opgeslagen. Als je nu weggaat kan dat verloren gaan.', label: 'Toch weggaan', cancel: 'Blijven', danger: true });

            if (!sure) {
                return false;
            }
        }

        leaving = true;
        window.location.assign(url);

        return true;
    }

    function wire() {
        $('[data-editor-add]').addEventListener('click', () => app.openInserter());
        $('[data-editor-undo]').addEventListener('click', () => app.undo());
        $('[data-editor-redo]').addEventListener('click', () => app.redo());
        $('[data-editor-publish]').addEventListener('click', publish);
        document.querySelectorAll('[data-editor-discard]').forEach((control) => control.addEventListener('click', () => {
            control.closest('details')?.removeAttribute('open');
            discard();
        }));
        document.querySelectorAll('[data-editor-width]').forEach((control) => control.addEventListener('click', () => {
            width = control.dataset.editorWidth;
            fit();
        }));
        new ResizeObserver(fit).observe(stage);

        document.querySelectorAll('[data-editor-leave]').forEach((link) => link.addEventListener('click', (event) => {
            if (!event.ctrlKey && !event.metaKey && !event.shiftKey) {
                event.preventDefault();
                leave(link.href);
            }
        }));

        const pages = $('[data-editor-pages]');
        pages.addEventListener('change', async () => {
            const url = pages.value;

            if (!(await leave(url))) {
                pages.value = [...pages.options].find((option) => option.defaultSelected).value;
            }
        });

        document.querySelectorAll('[data-editor-preview]').forEach((link) => link.addEventListener('click', (event) => {
            link.closest('details')?.removeAttribute('open');

            if (!app.saver.dirty) {
                return;
            }

            event.preventDefault();
            // Opened at once, or the browser blocks it; filled when the draft is saved.
            const tab = window.open('', '_blank');
            app.saver.flush().then(() => {
                if (tab) {
                    tab.location.assign(link.href);
                }
            });
        }));

        document.addEventListener('keydown', (event) => {
            if (event.defaultPrevented || event.target.closest?.('dialog')) {
                return;
            }

            if (app.shortcut(event)) {
                return;
            }

            if (event.key === 'Escape') {
                document.querySelectorAll('details[data-editor-menu][open]').forEach((menu) => menu.removeAttribute('open'));
                app.sidebar.setOpen(false);
            } else if (event.key === 'Delete' && app.selected && event.target.dataset?.focusId?.startsWith('outline-')) {
                app.removeBlock(app.selected.blockKey);
            }
        });
        document.addEventListener('click', (event) => {
            document.querySelectorAll('details[data-editor-menu][open]').forEach((menu) => {
                if (!menu.contains(event.target)) {
                    menu.removeAttribute('open');
                }
            });
        });
        // A file dropped beside the page must not open in the browser.
        window.addEventListener('dragover', (event) => event.preventDefault());
        window.addEventListener('drop', (event) => event.preventDefault());

        window.addEventListener('beforeunload', (event) => {
            if (!leaving && (app.saver.dirty || app.uploading)) {
                app.saver.leave();
                event.preventDefault();
                event.returnValue = '';
            }
        });
        document.addEventListener('visibilitychange', () => document.visibilityState === 'hidden' && app.saver.leave());

        const input = linkDialog.querySelector('[data-link-url]');
        linkDialog.querySelector('form').addEventListener('submit', (event) => {
            const action = event.submitter?.value ?? 'save';

            if (action === 'save' && !isSafeUrl(tidyUrl(input.value))) {
                event.preventDefault();
                const error = linkDialog.querySelector('[data-link-error]');
                error.hidden = false;
                input.setAttribute('aria-invalid', 'true');
                input.focus();
            }
        });
    }

    app.saver = createSaver({
        urls: config.urls,
        revision: config.revision,
        hasDraft: config.hasDraft,
        getBlocks: () => store.blocks,
        backupKey: `nvc-editor:${page}`,
        onStatus: status,
        onConflict: conflict,
        onInvalid: invalid,
        onLoggedOut: loggedOut,
    });
    app.canvas = createCanvas(app, frame);
    app.sidebar = createSidebar(app, sidebarRoot);
    app.inserter = createInserter(app, $('[data-editor-inserter]'));
    app.photos = createPhotos(app, $('[data-editor-file]'));

    wire();
    status('clean');
    updated();
    fit();

    if (config.hasDraft) {
        banner('draft', {
            message: 'Je ziet een concept met wijzigingen die nog niet op de website staan.',
            actions: [
                { label: 'Concept weggooien', run: () => discard() },
                { label: 'Verder werken', run: () => banner('draft', null) },
            ],
        });
    }

    // The website was changed elsewhere after this draft began: it cannot be saved on top.
    if (config.liveChanged) {
        app.saver.block({ reason: 'live' });
    }

    const leftover = app.saver.leftover();

    app.canvas.load(config.urls.document).then(() => {
        document.body.removeAttribute('data-editor-loading');
        app.sidebar.refresh();

        if (leftover) {
            banner('leftover', {
                tone: 'warning',
                message: 'Op dit apparaat staat nog werk van eerder dat niet is opgeslagen.',
                actions: [
                    {
                        label: 'Terughalen',
                        run: () => {
                            banner('leftover', null);
                            app.change((blocks) => blocks.splice(0, blocks.length, ...structuredClone(leftover)));
                        },
                    },
                    {
                        label: 'Weggooien',
                        run: () => {
                            banner('leftover', null);
                            app.saver.forget();
                        },
                    },
                ],
            });
        }
    }, () => {
        banner('load', {
            tone: 'error',
            message: 'De pagina kon niet worden geladen.',
            actions: [
                { label: 'Opnieuw proberen', run: () => window.location.reload() },
            ],
        });
    });
}

const source = document.getElementById('editor-config');

if (source) {
    start(JSON.parse(source.textContent));
}
