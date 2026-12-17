import { ref } from 'vue';

/**
 * Phase 11 PWA state: install prompt (beforeinstallprompt, dismissal
 * persisted for 14 days) and service-worker update prompt (waiting
 * worker -> user accepts -> SKIP_WAITING -> controllerchange reload).
 */
export const installPromptEvent = ref(null);
export const updateRegistration = ref(null);

const DISMISS_KEY = 'askastro.pwa.install-dismissed-at';
const DISMISS_DAYS = 14;

export function installDismissed() {
    try {
        const at = Number(localStorage.getItem(DISMISS_KEY) || 0);
        return at > 0 && Date.now() - at < DISMISS_DAYS * 24 * 60 * 60 * 1000;
    } catch {
        return false;
    }
}

export function dismissInstall() {
    try {
        localStorage.setItem(DISMISS_KEY, String(Date.now()));
    } catch {
        // Private mode: dismissal simply does not persist.
    }
    installPromptEvent.value = null;
}

export async function promptInstall() {
    const event = installPromptEvent.value;
    if (!event) return;
    installPromptEvent.value = null;
    await event.prompt();
    const choice = await event.userChoice.catch(() => null);
    if (choice?.outcome !== 'accepted') dismissInstall();
}

export function applyUpdate() {
    const registration = updateRegistration.value;
    if (registration?.waiting) {
        registration.waiting.postMessage({ type: 'SKIP_WAITING' });
    }
    updateRegistration.value = null;
}

export function dismissUpdate() {
    updateRegistration.value = null;
}

/** Purge cached public pages after an identity change (login/logout). */
export function purgePageCache() {
    navigator.serviceWorker?.controller?.postMessage({ type: 'PURGE_PAGES' });
}

let registered = false;

export function registerPwa() {
    if (registered || typeof window === 'undefined') return;
    registered = true;

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        if (!installDismissed()) installPromptEvent.value = event;
    });
    window.addEventListener('appinstalled', () => {
        installPromptEvent.value = null;
    });

    if (!import.meta.env.PROD || !('serviceWorker' in navigator)) return;

    let reloading = false;
    navigator.serviceWorker.addEventListener('controllerchange', () => {
        if (reloading) return;
        reloading = true;
        window.location.reload();
    });

    window.addEventListener('load', async () => {
        try {
            const registration = await navigator.serviceWorker.register('/sw.js');
            if (registration.waiting && navigator.serviceWorker.controller) {
                updateRegistration.value = registration;
            }
            registration.addEventListener('updatefound', () => {
                const worker = registration.installing;
                if (!worker) return;
                worker.addEventListener('statechange', () => {
                    if (worker.state === 'installed' && navigator.serviceWorker.controller) {
                        updateRegistration.value = registration;
                    }
                });
            });
        } catch {
            // PWA is progressive enhancement; the app works without it.
        }
    });
}
