// Run with: npm run test:js
import assert from 'node:assert/strict';
import { beforeEach, mock, test } from 'node:test';

const listeners = {};
let forms = [];
const listen = (type, listener) => {
    listeners[type] = listener;
};

globalThis.document = { addEventListener: listen, querySelectorAll: () => forms.filter((form) => form.dataset.sending) };
globalThis.window = { addEventListener: listen };
mock.timers.enable({ apis: ['setTimeout'] });

await import('../submit-once.js');

const formWith = (method = 'post') => {
    const button = { disabled: false };
    const form = { method, button, dataset: {}, querySelectorAll: () => [button] };
    forms.push(form);

    return form;
};

const submit = (form, defaultPrevented = false) => {
    const event = {
        target: form,
        defaultPrevented,
        preventDefault() {
            this.defaultPrevented = true;
        },
    };
    listeners.submit(event);

    return !event.defaultPrevented;
};

beforeEach(() => {
    mock.timers.tick(60000);
    forms = [];
});

test('a second submit is stopped and the button goes off after the form was read', () => {
    const form = formWith();

    assert.equal(submit(form), true);
    assert.equal(form.button.disabled, false);
    mock.timers.tick(0);
    assert.equal(form.button.disabled, true);
    assert.equal(submit(form), false);
});

test('coming back with the back button makes the form usable again', () => {
    const form = formWith();
    submit(form);
    mock.timers.tick(0);

    listeners.pageshow();

    assert.equal(form.button.disabled, false);
    assert.equal(submit(form), true);
});

test('a page that never arrives gives the button back', () => {
    const form = formWith();
    submit(form);

    mock.timers.tick(10000);

    assert.equal(form.button.disabled, false);
    assert.equal(submit(form), true);
});

test('a get form and a submit somebody else stopped are left alone', () => {
    const search = formWith('get');
    const checked = formWith();

    submit(search);
    submit(checked, true);
    mock.timers.tick(0);

    assert.equal(search.button.disabled, false);
    assert.equal(checked.button.disabled, false);
    assert.equal(submit(checked), true);
});
