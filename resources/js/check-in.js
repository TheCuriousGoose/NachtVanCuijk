const screen = document.querySelector('[data-check-in]');

if (screen) {
    const POLL_MS = 8000;
    const TIMEOUT_MS = 10000;
    const FIELDS = { is_present: 'present', has_paid_snack_car: 'paid' };

    const search = screen.querySelector('[data-check-in-search]');
    const rows = [...screen.querySelectorAll('[data-check-in-row]')];
    const byId = new Map(rows.map((row) => [Number(row.dataset.checkInRow), row]));
    const empty = screen.querySelector('[data-check-in-empty]');
    const alertBox = screen.querySelector('[data-check-in-alert]');
    const notice = screen.querySelector('[data-check-in-notice]');
    const live = screen.querySelector('[data-check-in-live]');
    const latest = Number(screen.dataset.latest);

    const failed = new Map();
    let saving = 0;
    let saves = 0;
    let loggedOut = false;
    let listChanged = false;
    let lastSync = new Date();

    // "Joel" finds "Joël".
    const plain = (text) => text.toLowerCase().normalize('NFD').replace(/\p{Diacritic}/gu, '');
    const haystacks = new Map(rows.map((row) => [row, plain(row.dataset.search)]));

    const link = (href, text) => {
        const anchor = document.createElement('a');
        anchor.href = href;
        anchor.textContent = text;

        return anchor;
    };

    const filter = () => {
        const words = plain(search.value).split(/\s+/).filter(Boolean);
        let found = 0;

        rows.forEach((row) => {
            const match = words.every((word) => haystacks.get(row).includes(word));
            row.hidden = !match;
            found += match ? 1 : 0;
        });

        empty.hidden = found > 0;
    };

    search.addEventListener('input', () => {
        filter();

        const url = new URL(window.location.href);
        url.hash = '';

        if (search.value.trim() === '') {
            url.searchParams.delete('q');
        } else {
            url.searchParams.set('q', search.value.trim());
        }

        window.history.replaceState(null, '', url);
    });

    // The next name replaces the last one.
    search.addEventListener('focus', () => search.select());

    screen.querySelector('[data-check-in-search-form]').addEventListener('submit', (event) => {
        event.preventDefault();
        filter();
        // Closes the keyboard of a phone.
        search.blur();
    });
    screen.querySelector('[data-check-in-submit]').hidden = true;

    const showCounts = (counts) => {
        Object.entries(counts).forEach(([name, value]) => {
            screen.querySelectorAll(`[data-check-in-count="${name}"]`).forEach((element) => {
                element.textContent = value;
            });
        });
    };

    const setPressed = (row, field, pressed) => {
        const button = row.querySelector(`button[name="${field}"]`);

        if (button) {
            button.setAttribute('aria-pressed', String(pressed));
            // The value of the button is what a press asks for.
            button.value = pressed ? '0' : '1';
        }
    };

    const say = (row, text, tone = '') => {
        const message = row.querySelector('[data-check-in-message]');
        message.textContent = text;
        message.className = tone ? `check-in__message check-in__message--${tone}` : 'check-in__message';
    };

    const showFailures = () => {
        alertBox.replaceChildren();
        alertBox.hidden = !loggedOut && failed.size === 0;

        if (loggedOut) {
            alertBox.append('Je bent uitgelogd. ');
        }

        if (failed.size > 0) {
            alertBox.append(`Niet opgeslagen: ${[...failed.values()].join(', ')}. `);
        }

        if (loggedOut) {
            alertBox.append(link(screen.dataset.reloadUrl, 'Opnieuw inloggen'));
        } else if (failed.size > 0) {
            alertBox.append('Tik de knop nog een keer aan.');
        }
    };

    const press = async (form, button) => {
        if (button.getAttribute('aria-busy') === 'true' || Date.now() < Number(button.dataset.lockedUntil ?? 0)) {
            return;
        }

        const row = form.closest('[data-check-in-row]');
        const key = `${row.dataset.checkInRow}:${button.name}`;
        const what = `${row.dataset.name} (${button.name === 'is_present' ? 'binnen' : 'betaald'})`;
        const body = new FormData(form, button);

        button.setAttribute('aria-busy', 'true');
        saving += 1;
        saves += 1;

        let status = 0;

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body,
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: AbortSignal.timeout(TIMEOUT_MS),
            });
            status = response.status;

            // A followed redirect (to the login page) saved nothing.
            if (!response.ok || response.redirected) {
                throw new Error('not saved');
            }

            const data = await response.json();

            setPressed(row, 'is_present', data.is_present);
            setPressed(row, 'has_paid_snack_car', data.has_paid_snack_car);
            showCounts(data.counts);
            say(row, data.message, data.changed ? '' : 'warning');
            live.textContent = data.message;
            failed.delete(key);
            // Otherwise the second tap of a double tap undoes the first.
            button.dataset.lockedUntil = String(Date.now() + 700);
        } catch {
            loggedOut = loggedOut || status === 401 || status === 419;
            failed.set(key, what);
            say(row, status === 404 ? 'Deze inschrijving bestaat niet meer.' : 'Niet opgeslagen.', 'error');
        } finally {
            button.removeAttribute('aria-busy');
            saving -= 1;
            showFailures();
        }
    };

    screen.addEventListener('submit', (event) => {
        const form = event.target.closest('[data-check-in-form]');

        if (form && event.submitter) {
            event.preventDefault();
            press(form, event.submitter);
        }
    });

    const poll = async () => {
        if (document.hidden || saving > 0 || loggedOut) {
            return;
        }

        const savesBefore = saves;

        try {
            const response = await fetch(screen.dataset.stateUrl, {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: AbortSignal.timeout(TIMEOUT_MS),
            });

            if (response.status === 401 || response.status === 419 || response.redirected) {
                loggedOut = true;
                showFailures();

                return;
            }

            if (!response.ok) {
                throw new Error('no state');
            }

            const state = await response.json();

            // A press during the request makes this answer old.
            if (saving > 0 || saves !== savesBefore) {
                return;
            }

            const marked = { present: new Set(state.present), paid: new Set(state.paid) };

            byId.forEach((row, id) => {
                Object.entries(FIELDS).forEach(([field, mark]) => {
                    const button = row.querySelector(`button[name="${field}"]`);
                    const pressed = marked[mark].has(id);

                    if (button && button.getAttribute('aria-pressed') !== String(pressed)) {
                        setPressed(row, field, pressed);
                        say(row, '');
                    }
                });
            });

            showCounts(state.counts);
            lastSync = new Date();
            listChanged = listChanged || state.latest !== latest || state.counts.total !== rows.length;
            notice.hidden = !listChanged;

            if (listChanged) {
                notice.replaceChildren('De lijst is veranderd. ', link(window.location.href, 'Opnieuw laden'));
            }
        } catch {
            const time = lastSync.toLocaleTimeString('nl-NL', { hour: '2-digit', minute: '2-digit' });
            notice.hidden = false;
            notice.textContent = `Geen verbinding. De lijst is van ${time}.`;
        }
    };

    window.setInterval(poll, POLL_MS);
    document.addEventListener('visibilitychange', poll);
    window.addEventListener('pageshow', poll);

    if (search.value !== '') {
        filter();
    }
}
