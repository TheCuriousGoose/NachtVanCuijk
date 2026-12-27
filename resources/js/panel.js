import './nav';
import './signup-classroom-field';
import './check-in';

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

// Messages that are on the page at load are not announced by themselves.
const live = document.querySelector('[data-live]');
const flash = document.querySelector('.alert');

if (live && flash) {
    window.setTimeout(() => {
        live.textContent = flash.textContent.trim();
    }, 500);
}

const showFailure = (element, status) => {
    if (status !== 401 && status !== 419) {
        element.textContent = 'Opslaan mislukt.';

        return;
    }

    const reload = document.createElement('a');
    reload.href = window.location.href;
    reload.textContent = 'Opnieuw laden';
    element.replaceChildren('Niet opgeslagen: je sessie is verlopen. ', reload);
};

const save = async (checkbox) => {
    const status = checkbox.parentElement.querySelector('[data-toggle-status]');
    const hadFocus = document.activeElement === checkbox;

    status.textContent = '';
    checkbox.disabled = true;

    try {
        const response = await fetch(checkbox.dataset.toggleUrl, {
            method: 'PATCH',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({ [checkbox.dataset.toggleField]: checkbox.checked }),
        });

        // A followed redirect (for example to the login page) did not save anything.
        if (!response.ok || response.redirected) {
            checkbox.checked = !checkbox.checked;
            showFailure(status, response.status);
        }
    } catch {
        checkbox.checked = !checkbox.checked;
        showFailure(status, 0);
    } finally {
        checkbox.disabled = false;

        if (hadFocus) {
            checkbox.focus();
        }
    }
};

document.querySelectorAll('[data-print]').forEach((button) => {
    button.hidden = false;
    button.addEventListener('click', () => window.print());
});

document.addEventListener('change', (event) => {
    if (event.target.matches('input[data-toggle-url]')) {
        save(event.target);
    }
});
