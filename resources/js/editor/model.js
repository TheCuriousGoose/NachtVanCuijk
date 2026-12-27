/*
 * The blocks of the page and every change that can be made to them, with undo and redo.
 * No DOM here, so node can test it.
 */

let counter = 0;

export function newKey() {
    counter += 1;

    return `n-${Date.now().toString(36)}${counter.toString(36)}${Math.random().toString(36).slice(2, 6)}`;
}

const copy = (value) => structuredClone(value);

export function createStore(blocks, { now = () => Date.now(), limit = 200 } = {}) {
    let current = copy(blocks);
    let past = [];
    let future = [];
    let last = null;

    return {
        get blocks() {
            return current;
        },
        get canUndo() {
            return past.length > 0;
        },
        get canRedo() {
            return future.length > 0;
        },
        /**
         * Runs a change on a copy. Changes with the same merge key shortly after each other
         * (typing in one field) are undone in one step. Returns false when nothing changed.
         */
        change(mutate, { merge = null, focus = null } = {}) {
            const next = copy(current);
            mutate(next);

            if (JSON.stringify(next) === JSON.stringify(current)) {
                return false;
            }

            const time = now();
            const joins = merge !== null && last?.merge === merge && time - last.time < 1500 && time - last.since < 8000;

            if (!joins) {
                past.push({ blocks: current, focus });
                past = past.slice(-limit);
            }

            last = { merge, time, since: joins ? last.since : time };
            current = next;
            future = [];

            return true;
        },
        breakMerge() {
            last = null;
        },
        undo() {
            const entry = past.pop();

            if (!entry) {
                return null;
            }

            future.push({ blocks: current, focus: entry.focus });
            current = entry.blocks;
            last = null;

            return entry;
        },
        redo() {
            const entry = future.pop();

            if (!entry) {
                return null;
            }

            past.push({ blocks: current, focus: entry.focus });
            current = entry.blocks;
            last = null;

            return entry;
        },
        /** After a discard: a new start without history. */
        reset(next) {
            current = copy(next);
            past = [];
            future = [];
            last = null;
        },
        /**
         * After publishing the server gives new blocks their ids. The history is given the same
         * keys and ids, so that undoing keeps changing the same rows. Steps that would bring back
         * an upload that no longer exists are dropped. kept: photos the server holds on to.
         */
        published(next, kept = []) {
            const keys = new Map();
            current.forEach((block, index) => {
                const saved = next[index];

                if (!saved || saved.type !== block.type) {
                    return;
                }

                keys.set(block.key, saved);
                // The server leaves out what was never filled in, and an emptied call to action text.
                const filled = (item) => Boolean(item.title || item.body || item.icon || item.link_label || item.link_url || item.image);
                block.items.filter((item) => filled(item) || (item.id !== null && block.type !== 'call-to-action')).forEach((item, at) => {
                    if (saved.items[at]) {
                        keys.set(item.key, saved.items[at]);
                    }
                });
            });
            const paths = new Set([...imagePaths(next), ...kept]);
            const renamed = (list) => list.map((block) => ({
                ...block,
                key: keys.get(block.key)?.key ?? block.key,
                id: keys.get(block.key)?.id ?? block.id,
                items: block.items.map((item) => ({
                    ...item,
                    key: keys.get(item.key)?.key ?? item.key,
                    id: keys.get(item.key)?.id ?? item.id,
                })),
            }));
            const usable = (entry) => imagePaths(entry.blocks).every((path) => !path.startsWith('storage/') || paths.has(path));
            const keep = (entries) => {
                const from = entries.findLastIndex((entry) => !usable(entry));

                return entries.slice(from + 1).map((entry) => ({ ...entry, blocks: renamed(entry.blocks) }));
            };
            past = keep(past);
            future = keep(future);
            current = copy(next);
            last = null;
        },
    };
}

export function imagePaths(blocks) {
    return blocks
        .flatMap((block) => [block.image?.path, ...block.items.map((item) => item.image?.path)])
        .filter(Boolean);
}

/* Finding ------------------------------------------------------------------------------------- */

export const findBlock = (blocks, key) => blocks.find((block) => block.key === key) ?? null;

export const findItem = (block, key) => block?.items.find((item) => item.key === key) ?? null;

/** The block or item a reference points at. */
export function target(blocks, { blockKey, itemKey = null }) {
    const block = findBlock(blocks, blockKey);

    return itemKey === null ? block : findItem(block, itemKey);
}

/** "items.i3.title" within block b1 gives { blockKey: 'b1', itemKey: 'i3', field: 'title' }. */
export function reference(blockKey, path) {
    const parts = path.split('.');

    return parts[0] === 'items'
        ? { blockKey, itemKey: parts[1], field: parts.slice(2).join('.') }
        : { blockKey, itemKey: null, field: path };
}

export const referencePath = ({ itemKey, field }) => (itemKey === null || itemKey === undefined ? field : `items.${itemKey}.${field}`);

export function setField(blocks, ref, value) {
    const owner = target(blocks, ref);

    if (!owner) {
        return;
    }

    // Clearing a field that was empty leaves it as it was.
    if (value === '' && (owner[ref.field] === null || owner[ref.field] === undefined || owner[ref.field] === '')) {
        return;
    }

    owner[ref.field] = value === '' ? null : value;
}

/* Blocks -------------------------------------------------------------------------------------- */

/** The hero is always first; it and fixed blocks cannot be hidden, copied or removed. */
export const isHero = (block) => block?.type === 'hero';

export const isFixed = (block, type) => Boolean(block?.fixed || type?.fixed);

export const canMove = (block) => !isHero(block);

export function moveRange(blocks) {
    return [blocks[0] && isHero(blocks[0]) ? 1 : 0, blocks.length - 1];
}

export function moveBlock(blocks, key, to) {
    const from = blocks.findIndex((block) => block.key === key);

    if (from === -1 || !canMove(blocks[from])) {
        return false;
    }

    const [min, max] = moveRange(blocks);
    const at = Math.max(min, Math.min(max, to));

    if (at === from) {
        return false;
    }

    blocks.splice(at, 0, ...blocks.splice(from, 1));

    return true;
}

export function canAdd(blocks, type) {
    if (!type || type.allowed === false) {
        return false;
    }

    const limit = type.max ?? 0;

    return !(limit > 0 && blocks.filter((block) => block.type === type.type).length >= limit);
}

/** How many items a new block of a type starts with, so there is something to click on. */
const STARTERS = { facts: 2, steps: 2, columns: 2 };

export function createItem() {
    return { key: newKey(), id: null, title: null, body: null, icon: null, link_label: null, link_url: null, image: null };
}

export function createBlock(type, heroTitle = null) {
    const count = Math.min(STARTERS[type.type] ?? 0, type.maxItems ?? 0);

    return {
        key: newKey(),
        id: null,
        type: type.type,
        visible: true,
        fixed: Boolean(type.fixed),
        title: type.type === 'hero' ? heroTitle : null,
        body: null,
        button_label: null,
        button_url: null,
        image: null,
        items: Array.from({ length: count }, createItem),
    };
}

export function insertBlock(blocks, block, index) {
    const min = blocks[0] && isHero(blocks[0]) ? 1 : 0;
    const at = isHero(block) ? 0 : Math.max(min, Math.min(blocks.length, index ?? blocks.length));
    blocks.splice(at, 0, block);

    return at;
}

export function duplicateBlock(blocks, key) {
    const index = blocks.findIndex((block) => block.key === key);

    if (index === -1) {
        return null;
    }

    const clone = copy(blocks[index]);
    clone.key = newKey();
    clone.id = null;
    clone.items.forEach((item) => {
        item.key = newKey();
        item.id = null;
    });
    blocks.splice(index + 1, 0, clone);

    return clone;
}

export function removeBlock(blocks, key) {
    const index = blocks.findIndex((block) => block.key === key);

    if (index !== -1) {
        blocks.splice(index, 1);
    }

    return index;
}

export function moveItem(block, key, to) {
    const from = block.items.findIndex((item) => item.key === key);
    const at = Math.max(0, Math.min(block.items.length - 1, to));

    if (from === -1 || at === from) {
        return false;
    }

    block.items.splice(at, 0, ...block.items.splice(from, 1));

    return true;
}

export function removeItem(block, key) {
    block.items = block.items.filter((item) => item.key !== key);
}
