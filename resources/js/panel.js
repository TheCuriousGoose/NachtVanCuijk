import './nav';
import './classroom';

// Checkboxes rendered by <x-panel.toggle> save themselves with a PATCH request.
const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

const failureMessage = (status) => {
    if (status === 401 || status === 419) {
        return 'Sessie verlopen. Ververs de pagina.';
    }

    return 'Opslaan mislukt.';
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
            status.textContent = failureMessage(response.status);
        }
    } catch {
        checkbox.checked = !checkbox.checked;
        status.textContent = failureMessage(0);
    } finally {
        checkbox.disabled = false;

        if (hadFocus) {
            checkbox.focus();
        }
    }
};

document.addEventListener('change', (event) => {
    if (event.target.matches('input[data-toggle-url]')) {
        save(event.target);
    }
});
