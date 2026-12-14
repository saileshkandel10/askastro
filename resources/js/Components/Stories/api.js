/** Story JSON helpers: fetch with the XSRF cookie, { success, data } envelope. */

export function xsrfToken() {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);
    return match ? decodeURIComponent(match[1]) : '';
}

const TOKEN_KEY = 'askastro.story_viewer_token';

export function viewerToken() {
    try {
        return window.localStorage.getItem(TOKEN_KEY) || '';
    } catch {
        return '';
    }
}

export function rememberViewerToken(token) {
    if (!token) return;
    try {
        window.localStorage.setItem(TOKEN_KEY, token);
    } catch {
        // Private mode: guest views simply won't dedupe across visits.
    }
}

export async function storyFetch(url, { method = 'GET', body = undefined } = {}) {
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
            ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}),
        },
        body: body === undefined ? undefined : JSON.stringify(body),
    });
    const payload = await response.json().catch(() => null);
    if (!response.ok || payload?.success === false) {
        throw new Error(payload?.error?.message || payload?.message || `Request failed (${response.status})`);
    }
    return payload?.data ?? payload;
}
