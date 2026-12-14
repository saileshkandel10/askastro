/**
 * Shared helpers for Phase 4 consultation surfaces.
 *
 * All money is integer paisa from the server; formatting here is display
 * only. XHR calls use fetch with the XSRF cookie (read fresh — it rotates
 * on login) and Accept: application/json so the backend returns the
 * { success, data } / { success: false, error: { code, message } } envelope.
 */

export function xsrfToken() {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);
    return match ? decodeURIComponent(match[1]) : '';
}

export class ConsultationApiError extends Error {
    constructor(message, { code = null, status = null, errors = null } = {}) {
        super(message);
        this.code = code;
        this.status = status;
        this.errors = errors;
    }
}

/**
 * JSON XHR against the consultation endpoints. Resolves with `data`;
 * rejects with ConsultationApiError carrying the server message.
 * Pass a FormData body for multipart uploads.
 */
export async function apiFetch(url, { method = 'GET', body = undefined } = {}) {
    const isFormData = typeof FormData !== 'undefined' && body instanceof FormData;
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
            ...(body !== undefined && !isFormData ? { 'Content-Type': 'application/json' } : {}),
        },
        body: body === undefined ? undefined : isFormData ? body : JSON.stringify(body),
    });

    let payload = null;
    try {
        payload = await response.json();
    } catch {
        // Non-JSON response (e.g. session expired redirect page).
    }

    if (!response.ok || payload?.success === false) {
        const validation = payload?.errors
            ? Object.values(payload.errors).flat().filter(Boolean).join(' ')
            : null;
        throw new ConsultationApiError(
            payload?.error?.message || validation || payload?.message || `Request failed (${response.status})`,
            { code: payload?.error?.code ?? null, status: response.status, errors: payload?.errors ?? null },
        );
    }

    return payload?.data ?? payload;
}

export function formatMoney(paisa, currency, locale) {
    const code = currency || 'NPR';
    const amount = (Number(paisa) || 0) / 100;
    return `${code} ${amount.toLocaleString(locale || 'en', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    })}`;
}

/** mm:ss (or h:mm:ss past an hour) for elapsed/billed display. */
export function formatDuration(totalSeconds) {
    const seconds = Math.max(0, Math.floor(Number(totalSeconds) || 0));
    const h = Math.floor(seconds / 3600);
    const m = Math.floor((seconds % 3600) / 60);
    const s = seconds % 60;
    const mm = h > 0 ? String(m).padStart(2, '0') : String(m);
    return `${h > 0 ? `${h}:` : ''}${mm}:${String(s).padStart(2, '0')}`;
}

export function stateTone(state) {
    return {
        requested: 'warning',
        accepted: 'royal',
        connecting: 'warning',
        active: 'success',
        ending: 'warning',
        completed: 'success',
        rejected: 'danger',
        cancelled: 'neutral',
        expired: 'neutral',
        failed: 'danger',
        disputed: 'danger',
    }[state] || 'neutral';
}

export function disputeTone(status) {
    return { open: 'warning', under_review: 'royal', resolved: 'success', rejected: 'neutral' }[status] || 'neutral';
}

export const CONSULTATION_STATES = [
    'requested', 'accepted', 'connecting', 'active', 'ending',
    'completed', 'rejected', 'cancelled', 'expired', 'failed', 'disputed',
];

export const TERMINAL_STATES = ['completed', 'rejected', 'cancelled', 'expired', 'failed', 'disputed'];
