/*
 * Saves the blocks to the draft shortly after every change. Work is never thrown away: without a
 * connection or a login it is kept, also in this browser, and tried again.
 */
import { isLoggedOut, refreshToken, request } from './api.js';

const WAIT = 1200;
const RETRY = [3000, 8000, 20000, 30000];

export function createSaver({ urls, revision, hasDraft, getBlocks, backupKey, onStatus, onConflict, onInvalid, onLoggedOut }) {
    let saved = JSON.stringify(getBlocks());
    let rejected = null;
    let timer = null;
    let running = null;
    let attempts = 0;
    let status = 'clean';

    const saver = {
        revision,
        hasDraft,
        conflict: null,
        loggedOut: false,
        get status() {
            return status;
        },
        get dirty() {
            return JSON.stringify(getBlocks()) !== saved;
        },
        schedule() {
            backup();
            clearTimeout(timer);

            if (!saver.dirty) {
                set(running ? 'saving' : 'clean');

                return;
            }

            if (saver.conflict || saver.loggedOut) {
                return;
            }

            set('pending');
            timer = setTimeout(save, WAIT);
        },
        /** Saves now; false when the work could not be saved. */
        async flush() {
            clearTimeout(timer);

            for (let round = 0; round < 3; round += 1) {
                if (running) {
                    await running;
                } else if (saver.dirty) {
                    await save();
                } else {
                    return true;
                }
            }

            return !saver.dirty;
        },
        /** Last chance when the tab goes away; the request outlives the page. */
        leave() {
            const blocks = JSON.stringify(getBlocks());

            if (blocks !== saved && !running && !saver.conflict && !saver.loggedOut && blocks.length < 60000) {
                save({ keepalive: true });
            }
        },
        async retry() {
            if (saver.loggedOut) {
                if (!(await refreshToken())) {
                    return false;
                }

                saver.loggedOut = false;
                onLoggedOut(false);
            }

            rejected = null;

            return saver.flush();
        },
        /** After publishing or discarding the server's blocks are the saved state. */
        adopt(next, nextRevision, draft) {
            clearTimeout(timer);
            saver.revision = nextRevision;
            saver.hasDraft = draft;
            saver.conflict = null;
            saved = JSON.stringify(next);
            rejected = null;
            forget();
            set('clean');
        },
        block(conflict) {
            saver.conflict = conflict;
            clearTimeout(timer);
            set('conflict');
            onConflict(conflict);
        },
        loggedOutNow() {
            saver.loggedOut = true;
            set('loggedout');
            onLoggedOut(true);
        },
        /** Work of an earlier visit that never reached the server. */
        leftover() {
            try {
                const stored = JSON.parse(localStorage.getItem(backupKey) ?? 'null');

                return stored && stored.revision === saver.revision && JSON.stringify(stored.blocks) !== saved ? stored.blocks : null;
            } catch {
                return null;
            }
        },
        forget,
    };

    function set(next) {
        status = next;
        onStatus(next);
    }

    function backup() {
        try {
            if (saver.dirty) {
                localStorage.setItem(backupKey, JSON.stringify({ revision: saver.revision, blocks: getBlocks() }));
            } else {
                forget();
            }
        } catch {
            // A full or blocked storage only costs the extra safety net.
        }
    }

    function forget() {
        try {
            localStorage.removeItem(backupKey);
        } catch {
            // Nothing to do.
        }
    }

    function save({ keepalive = false } = {}) {
        if (running || saver.conflict || saver.loggedOut) {
            return running;
        }

        const blocks = JSON.stringify(getBlocks());

        if (blocks === saved) {
            set('clean');

            return null;
        }

        if (blocks === rejected) {
            set('invalid');

            return null;
        }

        set('saving');
        running = send(blocks, keepalive).finally(() => {
            running = null;

            // Typing went on while saving.
            if (status === 'saved' && saver.dirty) {
                saver.schedule();
            }
        });

        return running;
    }

    async function send(blocks, keepalive) {
        const response = await request('PUT', urls.draft, { revision: saver.revision, blocks: JSON.parse(blocks) }, { keepalive });

        if (response.ok) {
            saver.revision = response.data.revision;
            saver.hasDraft = true;
            saved = blocks;
            rejected = null;
            attempts = 0;
            backup();
            onInvalid(null);
            set('saved');
        } else if (response.status === 409) {
            saver.block(response.data);
        } else if (response.status === 422) {
            rejected = blocks;
            set('invalid');
            onInvalid(response.data);
        } else if (isLoggedOut(response.status)) {
            saver.loggedOutNow();
        } else {
            set(response.status === 0 ? 'offline' : 'error');
            const wait = RETRY[Math.min(attempts, RETRY.length - 1)];
            attempts += 1;
            clearTimeout(timer);
            timer = setTimeout(save, wait);
        }
    }

    window.addEventListener('online', () => saver.dirty && save());
    // Back from logging in on another tab.
    window.addEventListener('focus', () => saver.loggedOut && saver.retry());

    return saver;
}
