import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Pusher = Pusher;

/**
 * Reverb/Echo setup (Phase 4). Guarded: when VITE_REVERB_APP_KEY is empty
 * (Reverb not configured) window.Echo stays null and every live surface
 * falls back to HTTP polling — the app must work without realtime.
 *
 * Private-channel auth goes to /broadcasting/auth with the XSRF cookie read
 * fresh on each authorization (the token rotates on login, and Inertia
 * navigations do not reload this module).
 */
function xsrfToken() {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);
    return match ? decodeURIComponent(match[1]) : '';
}

const key = import.meta.env.VITE_REVERB_APP_KEY;

if (key) {
    window.Echo = new Echo({
        broadcaster: 'reverb',
        key,
        wsHost: import.meta.env.VITE_REVERB_HOST,
        wsPort: import.meta.env.VITE_REVERB_PORT ?? 80,
        wssPort: import.meta.env.VITE_REVERB_PORT ?? 443,
        forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'https') === 'https',
        enabledTransports: ['ws', 'wss'],
        authorizer: (channel) => ({
            authorize(socketId, callback) {
                fetch('/broadcasting/auth', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-XSRF-TOKEN': xsrfToken(),
                    },
                    body: new URLSearchParams({
                        socket_id: socketId,
                        channel_name: channel.name,
                    }),
                })
                    .then(async (response) => {
                        if (!response.ok) throw new Error(`Broadcast auth failed (${response.status})`);
                        callback(null, await response.json());
                    })
                    .catch((error) => callback(error, null));
            },
        }),
    });
} else {
    window.Echo = null;
}

/** True when realtime is configured in this build. */
export function echoAvailable() {
    return Boolean(window.Echo);
}
