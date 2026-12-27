/* Talking to the server. Every call answers { ok, status, data }; status 0 means no connection. */

const meta = () => document.querySelector('meta[name="csrf-token"]');

export async function request(method, url, body = null, { keepalive = false } = {}) {
    const json = body !== null && !(body instanceof FormData);

    try {
        const response = await fetch(url, {
            method,
            credentials: 'same-origin',
            keepalive,
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': meta()?.content ?? '',
                'X-Requested-With': 'XMLHttpRequest',
                ...(json ? { 'Content-Type': 'application/json' } : {}),
            },
            body: json ? JSON.stringify(body) : body,
        });

        // A followed redirect is the login page: nothing was done.
        if (response.redirected) {
            return { ok: false, status: 401, data: {} };
        }

        const data = await response.json().catch(() => null);

        // An error page or login form where an answer was expected.
        if (data === null && response.ok) {
            return { ok: false, status: 500, data: {} };
        }

        return { ok: response.ok, status: response.status, data: data ?? {} };
    } catch {
        return { ok: false, status: 0, data: {} };
    }
}

export const isLoggedOut = (status) => status === 401 || status === 419;

/** After logging in again in another tab the old token is no longer accepted. */
export async function refreshToken() {
    try {
        const response = await fetch(window.location.href, { credentials: 'same-origin' });
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const token = page.querySelector('meta[name="csrf-token"]')?.content;

        // The login page has a token too; only the editor itself proves the person is back.
        if (response.ok && !response.redirected && token) {
            meta().content = token;

            return true;
        }
    } catch {
        // No connection; the next try will tell.
    }

    return false;
}
