/* ASK ASTRO service worker — Phase 11.
 *
 * Caching policy (security-critical, mirrored in config/pwa.php and
 * asserted by tests/Feature/Phase11 + scripts/test-sw.mjs):
 *
 *  - NEVER cache: non-GET requests, cross-origin requests, requests with
 *    an Authorization header, Inertia XHR (JSON props embed auth.user),
 *    any DENYLIST path (api/admin/wallet/chat/birth-profiles/reports/
 *    auth/account areas), or any response marked private/no-store.
 *  - Public page navigations: network-first. A copy is stored ONLY when
 *    the server marks the response `X-PWA-Cacheable: public`, which the
 *    SecurityHeaders middleware sends exclusively for guest GETs on
 *    allowlisted public paths — authenticated HTML (which embeds the
 *    user in Inertia props) is served `Cache-Control: private,
 *    no-store` and is never stored. Offline, a stored guest copy or
 *    /offline.html is served.
 *  - Static assets (/build/* hashed bundles, /icons/*, fonts/images):
 *    stale-while-revalidate.
 *  - On login/logout the page posts PURGE_PAGES so no guest/auth page
 *    copies survive an identity change on a shared device.
 *  - Updates: a new worker waits; the page shows an update prompt and
 *    posts SKIP_WAITING only when the user accepts.
 */
const VERSION = 'v2';
const SHELL_CACHE = `ask-astro-shell-${VERSION}`;
const PAGE_CACHE = `ask-astro-pages-${VERSION}`;
const ASSET_CACHE = `ask-astro-assets-${VERSION}`;
const KNOWN_CACHES = [SHELL_CACHE, PAGE_CACHE, ASSET_CACHE];
const APP_SHELL = [
    '/offline.html',
    '/manifest.webmanifest',
    '/icons/icon-192.png',
    '/icons/icon-512.png',
    '/icons/icon-maskable-512.png',
    '/icons/apple-touch-icon.png',
];

// Paths that must NEVER be cached. An entry matches the exact path or
// anything under it ('/admin' matches '/admin/users', never '/admins').
// Keep in sync with config/pwa.php 'denylist'.
const DENYLIST = [
    '/api',
    '/admin',
    '/dashboard',
    '/wallet',
    '/consultations',
    '/astrologer',
    '/profile',
    '/notifications',
    '/support',
    '/referrals',
    '/membership',
    '/login',
    '/register',
    '/forgot-password',
    '/reset-password',
    '/email',
    '/auth',
    '/payments',
    '/broadcasting',
    '/horizon',
    '/ai-astro',
    '/kundli',
    '/matchmaking',
    '/birth-profiles',
    '/favorites',
    '/gifts/history',
    '/live',
    '/stories/manage',
    '/e-puja/bookings',
    '/e-puja/provider',
    '/shop/cart',
    '/shop/checkout',
    '/shop/orders',
    '/shop/vendor',
    '/shop/wishlist',
    '/courses/my-learning',
    '/courses/learn',
    '/courses/instructor',
    '/courses/lessons',
];

// Public pages eligible for network-first + guest-copy fallback.
// '/live' and '/stories' listings are handled specially below because
// their sub-paths are private/stateful. Keep in sync with
// config/pwa.php 'public_pages'.
const PUBLIC_PAGES = [
    '/astrologers',
    '/panchang',
    '/muhurat',
    '/horoscope',
    '/e-puja',
    '/shop',
    '/courses',
    '/blog',
    '/about',
    '/contact',
    '/faq',
    '/terms',
    '/privacy',
    '/refund-policy',
    '/disclaimer',
    '/pages',
    '/gifts',
];
const PUBLIC_EXACT = ['/', '/live', '/stories', '/offline.html'];

const STATIC_EXT = /\.(?:css|js|mjs|woff2?|ttf|png|jpe?g|webp|svg|gif|ico)$/i;

function matchesPath(pathname, entry) {
    return pathname === entry || pathname.startsWith(entry + '/');
}

function isDenylisted(pathname) {
    if (PUBLIC_EXACT.includes(pathname)) return false;
    return DENYLIST.some((entry) => matchesPath(pathname, entry));
}

function isPublicPage(pathname) {
    if (PUBLIC_EXACT.includes(pathname)) return true;
    return PUBLIC_PAGES.some((entry) => matchesPath(pathname, entry));
}

function isStaticAsset(pathname) {
    // /storage may hold user uploads; only cache images there, never
    // documents. Private files are not on the public disk at all.
    if (pathname.startsWith('/storage/')) {
        return /\.(?:png|jpe?g|webp|gif|svg)$/i.test(pathname);
    }
    return pathname.startsWith('/build/') || pathname.startsWith('/icons/') || STATIC_EXT.test(pathname);
}

function responseCacheable(response) {
    if (!response || !response.ok || response.type === 'opaque') return false;
    const cc = (response.headers.get('Cache-Control') || '').toLowerCase();
    if (cc.includes('no-store') || cc.includes('private')) return false;
    return true;
}

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(SHELL_CACHE).then((cache) => cache.addAll(APP_SHELL)));
    // No skipWaiting: updates wait for the user's prompt (see message).
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) => Promise.all(keys.filter((key) => !KNOWN_CACHES.includes(key)).map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('message', (event) => {
    if (event.data?.type === 'SKIP_WAITING') {
        self.skipWaiting();
    }
    if (event.data?.type === 'PURGE_PAGES') {
        event.waitUntil(caches.delete(PAGE_CACHE));
    }
});

self.addEventListener('fetch', (event) => {
    const { request } = event;
    if (request.method !== 'GET') return;

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;
    if (request.headers.get('Authorization')) return;
    if (request.headers.get('X-Inertia')) return; // JSON props embed auth
    if (isDenylisted(url.pathname)) return;

    if (request.mode === 'navigate' && isPublicPage(url.pathname)) {
        event.respondWith(
            fetch(request)
                .then((response) => {
                    // Store only server-marked guest/public copies.
                    if (responseCacheable(response) && response.headers.get('X-PWA-Cacheable') === 'public') {
                        const copy = response.clone();
                        caches.open(PAGE_CACHE).then((cache) => cache.put(request, copy));
                    }
                    return response;
                })
                .catch(async () => {
                    const pages = await caches.open(PAGE_CACHE);
                    const cached = await pages.match(request, { ignoreSearch: true });
                    if (cached) return cached;
                    const shell = await caches.open(SHELL_CACHE);
                    return (await shell.match('/offline.html')) || Response.error();
                }),
        );
        return;
    }

    if (isStaticAsset(url.pathname)) {
        event.respondWith(
            caches.open(ASSET_CACHE).then(async (cache) => {
                const cached = await cache.match(request);
                const network = fetch(request)
                    .then((response) => {
                        if (responseCacheable(response)) {
                            cache.put(request, response.clone());
                        }
                        return response;
                    })
                    .catch(() => cached);
                return cached || network;
            }),
        );
        return;
    }
    // Everything else: network only, untouched.
});

// Web Push (Phase 11): payload is JSON {title, body, url} encrypted by
// the server (RFC 8291); the browser decrypts before this event.
self.addEventListener('push', (event) => {
    let data = {};
    try {
        data = event.data ? event.data.json() : {};
    } catch {
        data = { body: event.data ? event.data.text() : '' };
    }
    const title = data.title || 'ASK ASTRO';
    event.waitUntil(
        self.registration.showNotification(title, {
            body: data.body || '',
            icon: '/icons/icon-192.png',
            badge: '/icons/icon-96.png',
            data: { url: typeof data.url === 'string' && data.url.startsWith('/') && !data.url.startsWith('//') ? data.url : '/' },
        }),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const target = event.notification.data?.url || '/';
    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clients) => {
            for (const client of clients) {
                if ('focus' in client) {
                    client.navigate(target);
                    return client.focus();
                }
            }
            return self.clients.openWindow(target);
        }),
    );
});
