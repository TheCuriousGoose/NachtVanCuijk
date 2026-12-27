/* Choosing and uploading photos. An upload only changes the draft. */
import { isLoggedOut, request } from './api.js';
import { createItem, findBlock, target } from './model.js';
import { announce, toast } from './ui.js';

const MAX_BYTES = 15360 * 1024;
const TYPES = ['image/jpeg', 'image/png', 'image/webp'];

export function createPhotos(app, input) {
    let receive = null;

    input.addEventListener('change', () => {
        const files = [...input.files];
        input.value = '';

        if (files.length) {
            receive?.(files);
        }
    });

    function choose(multiple, then) {
        receive = then;
        input.multiple = multiple;
        input.click();
    }

    async function send(file, ref) {
        if (!TYPES.includes(file.type)) {
            toast(`"${file.name}" is geen foto die kan. Kies een JPG, PNG of WebP.`, { tone: 'error' });

            return null;
        }

        if (file.size > MAX_BYTES) {
            toast(`"${file.name}" is te groot: hooguit 15 MB.`, { tone: 'error' });

            return null;
        }

        const form = new FormData();
        form.append('photo', file);
        const done = app.canvas.progress(ref, 'Foto wordt geüpload…');
        app.uploading += 1;
        announce('Foto wordt geüpload.');

        try {
            const response = await request('POST', app.config.urls.photos, form);

            if (response.ok) {
                return response.data;
            }

            if (isLoggedOut(response.status)) {
                app.saver.loggedOutNow();
                toast('De foto is niet geüpload omdat je bent uitgelogd. Kies hem daarna opnieuw.', { tone: 'error' });
            } else if (response.status === 0) {
                toast('Geen verbinding: de foto is niet geüpload. Probeer het zo nog eens.', { tone: 'error' });
            } else if (response.status === 413) {
                toast(`"${file.name}" is te groot voor de server.`, { tone: 'error' });
            } else {
                const first = Object.values(response.data.errors ?? {})[0]?.[0];
                toast(first ?? 'De foto kon niet worden geüpload. Probeer een andere.', { tone: 'error' });
            }

            return null;
        } finally {
            app.uploading -= 1;
            done();
        }
    }

    async function replace(ref, file) {
        const uploaded = await send(file, ref);

        if (!uploaded) {
            return;
        }

        app.store.breakMerge();
        const changed = app.change((blocks) => {
            const owner = target(blocks, ref);

            if (owner) {
                // The description belonged to the old picture.
                owner.image = { path: uploaded.path, url: uploaded.url, alt: null, focus: 'center' };
            }
        });

        if (changed) {
            announce('Foto geplaatst.');
            toast('Foto geplaatst. Zet er rechts bij wat erop te zien is.');
        }
    }

    async function add(blockKey, files) {
        const block = findBlock(app.store.blocks, blockKey);
        const room = (app.type(block?.type)?.maxItems ?? 0) - (block?.items.length ?? 0);

        if (files.length > room) {
            toast(room > 0 ? `Er passen nog ${room} foto's in dit blok; de rest is overgeslagen.` : "Dit blok is vol.", { tone: 'error' });
        }

        let added = 0;

        for (const file of files.slice(0, Math.max(0, room))) {
            const uploaded = await send(file, { blockKey, itemKey: null });

            if (uploaded) {
                app.store.breakMerge();
                app.change((blocks) => {
                    findBlock(blocks, blockKey)?.items.push({ ...createItem(), image: { path: uploaded.path, url: uploaded.url, alt: null, focus: 'center' } });
                });
                added += 1;
            }
        }

        if (added) {
            announce(added === 1 ? 'Foto toegevoegd.' : `${added} foto's toegevoegd.`);
        }
    }

    return {
        pick: (ref) => choose(false, ([file]) => replace(ref, file)),
        pickMany: (blockKey) => choose(true, (files) => add(blockKey, files)),
        replace,
        add,
    };
}
