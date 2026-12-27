// Run with: npm run test:js
import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    canAdd, createBlock, createStore, duplicateBlock, insertBlock, moveBlock, reference, removeBlock, setField,
} from '../model.js';

const block = (key, type = 'text-image', extra = {}) => ({
    key, id: Number(key.slice(1)) || null, type, visible: true, title: key, body: null, button_label: null, button_url: null, image: null, items: [], ...extra,
});

const keys = (blocks) => blocks.map((one) => one.key).join(' ');

test('undo and redo walk through every change, typing in one field as one step', () => {
    let time = 0;
    const store = createStore([block('b1')], { now: () => time });
    const type = (value) => store.change((blocks) => setField(blocks, { blockKey: 'b1', itemKey: null, field: 'title' }, value), { merge: 'b1.title' });

    type('a');
    time += 200;
    type('ab');
    time += 5000;
    type('abc');
    store.change((blocks) => removeBlock(blocks, 'b1'));

    assert.equal(store.blocks.length, 0);
    store.undo();
    assert.equal(store.blocks[0].title, 'abc');
    store.undo();
    assert.equal(store.blocks[0].title, 'ab');
    store.undo();
    assert.equal(store.blocks[0].title, 'b1');
    assert.equal(store.canUndo, false);
    store.redo();
    store.redo();
    store.redo();
    assert.equal(store.blocks.length, 0);
});

test('a change that changes nothing is no step, and an empty field stays null', () => {
    const store = createStore([block('b1')]);

    assert.equal(store.change((blocks) => setField(blocks, { blockKey: 'b1', itemKey: null, field: 'body' }, '')), false);
    assert.equal(store.blocks[0].body, null);
    assert.equal(store.canUndo, false);
});

test('the hero stays first and cannot be moved', () => {
    const blocks = [block('b1', 'hero'), block('b2'), block('b3')];

    assert.equal(moveBlock(blocks, 'b1', 2), false);
    moveBlock(blocks, 'b3', 0);
    assert.equal(keys(blocks), 'b1 b3 b2');
    insertBlock(blocks, block('n1'), 0);
    assert.equal(keys(blocks), 'b1 n1 b3 b2');
});

test('a fixed block can be moved', () => {
    const blocks = [block('b1'), block('b2', 'signup-form', { fixed: true })];

    assert.equal(moveBlock(blocks, 'b2', 0), true);
    assert.equal(keys(blocks), 'b2 b1');
});

test('a copy is new, with new items', () => {
    const blocks = [block('b1', 'steps', { items: [{ key: 'i1', id: 1, title: 'x' }] })];
    const clone = duplicateBlock(blocks, 'b1');

    assert.equal(blocks.length, 2);
    assert.equal(clone.id, null);
    assert.notEqual(clone.key, 'b1');
    assert.equal(clone.items[0].id, null);
    assert.notEqual(clone.items[0].key, 'i1');
    assert.equal(blocks[0].items[0].id, 1);
});

test('limits of a type are respected', () => {
    const type = { type: 'sponsors', max: 1, allowed: true };

    assert.equal(canAdd([], type), true);
    assert.equal(canAdd([block('b1', 'sponsors')], type), false);
    assert.equal(canAdd([], { ...type, allowed: false }), false);
    assert.equal(canAdd([block('b1', 'photos')], { type: 'photos', max: null }), true);
    assert.equal(createBlock({ type: 'facts', maxItems: 8 }).items.length, 2);
});

test('a new opening photo starts with the title of an own page', () => {
    assert.equal(createBlock({ type: 'hero' }, 'Huisregels').title, 'Huisregels');
});

test('after publishing the history uses the new ids', () => {
    const store = createStore([block('b1')]);
    store.change((blocks) => blocks.push({ ...block('n9'), id: null }));
    store.change((blocks) => setField(blocks, { blockKey: 'n9', itemKey: null, field: 'title' }, 'nieuw'));
    store.published([block('b1'), { ...block('b7'), title: 'nieuw' }]);
    store.undo();

    assert.equal(keys(store.blocks), 'b1 b7');
    assert.equal(store.blocks[1].id, 7);
});

test('after publishing no step brings back a photo that was removed from the server', () => {
    const photo = (path) => ({ path, url: path, alt: null, focus: 'center' });
    const store = createStore([block('b1', 'text-image', { image: photo('storage/blocks/oud-1x1.webp') })]);
    store.change((blocks) => {
        blocks[0].image = photo('storage/blocks/nieuw-1x1.webp');
    });
    store.published(structuredClone(store.blocks));

    assert.equal(store.canUndo, false);
});

test('references to fields of blocks and items', () => {
    assert.deepEqual(reference('b1', 'title'), { blockKey: 'b1', itemKey: null, field: 'title' });
    assert.deepEqual(reference('b1', 'items.i3.body'), { blockKey: 'b1', itemKey: 'i3', field: 'body' });
});
