// "submit" fires only after the browser's own checks, so an invalid form stays usable.
const WAIT = 10000;

const buttons = (form) => form.querySelectorAll('button:not([type="button"])');

const ready = (form) => {
    delete form.dataset.sending;
    buttons(form).forEach((button) => {
        button.disabled = false;
    });
};

document.addEventListener('submit', (event) => {
    const form = event.target;

    if (event.defaultPrevented || form.method !== 'post') {
        return;
    }

    if (form.dataset.sending) {
        event.preventDefault();

        return;
    }

    form.dataset.sending = 'true';

    // Disabled after the browser has read the form.
    setTimeout(() => buttons(form).forEach((button) => {
        button.disabled = true;
    }), 0);

    // A page that never arrives (no connection, or stopped) must not leave a dead button.
    setTimeout(() => ready(form), WAIT);
});

// The back button restores the page with the button still disabled.
window.addEventListener('pageshow', () => document.querySelectorAll('form[data-sending]').forEach(ready));
