#!/usr/bin/env node
/**
 * Phase 11 service-worker behavior test: loads public/sw.js in a fake
 * SW scope and asserts the cache policy — denylisted/private/API/auth
 * requests are never intercepted or stored, public guest pages are
 * network-first with offline fallback, static assets are
 * stale-while-revalidate. Run: node scripts/test-sw.mjs
 */
import { readFileSync } from 'node:fs';
import assert from 'node:assert';

const handlers = {};
const stores = new Map(); // cache name -> Map(url -> response)

function makeCache(name) {
    if (!stores.has(name)) stores.set(name, new Map());
    const store = stores.get(name);
    return {
        async addAll(urls) { for (const u of urls) store.set(new URL(u, origin).href, fakeResponse('shell')); },
        async put(request, response) { store.set(typeof request === 'string' ? new URL(request, origin).href : request.url, response); },
        async match(request) {
            const url = typeof request === 'string' ? new URL(request, origin).href : request.url;
            return store.get(url) || store.get(url.split('?')[0]);
        },
    };
}

const origin = 'https://askastro.example';
let fetchBehavior = async () => fakeResponse('network');

function fakeResponse(body, headers = {}) {
    return {
        ok: true, status: 200, type: 'basic', body,
        headers: new Headers(headers),
        clone() { return fakeResponse(body, headers); },
    };
}

globalThis.self = {
    location: { origin },
    addEventListener: (type, fn) => { handlers[type] = fn; },
    skipWaiting: async () => {},
    clients: { claim: async () => {}, matchAll: async () => [], openWindow: async () => {} },
    registration: { showNotification: async () => {} },
};
globalThis.caches = {
    open: async (name) => makeCache(name),
    keys: async () => [...stores.keys()],
    delete: async (name) => stores.delete(name),
    match: async (request) => {
        for (const name of stores.keys()) {
            const hit = await makeCache(name).match(request);
            if (hit) return hit;
        }
        return undefined;
    },
};
globalThis.fetch = (request) => fetchBehavior(request);

eval(readFileSync(new URL('../public/sw.js', import.meta.url), 'utf8'));

function dispatchFetch({ url, method = 'GET', mode = 'navigate', headers = {} }) {
    let responded = null;
    const request = {
        url: new URL(url, origin).href, method, mode,
        headers: new Headers(headers),
    };
    handlers.fetch({ request, respondWith: (p) => { responded = p; }, waitUntil: () => {} });
    return responded;
}

const tick = () => new Promise((r) => setTimeout(r, 10));

// Install precaches the shell only.
let installDone;
handlers.install({ waitUntil: (p) => { installDone = p; } });
await installDone;
const shellUrls = [...stores.values()].flatMap((m) => [...m.keys()]);
assert.ok(shellUrls.some((u) => u.endsWith('/offline.html')), 'offline shell precached');
assert.ok(!shellUrls.some((u) => u.includes('/wallet')), 'no private shell entries');

// Denylist: never intercepted.
for (const path of ['/api/v1/wallet', '/admin/users', '/wallet', '/dashboard',
    '/consultations/abc', '/profile/security', '/login', '/birth-profiles',
    '/kundli/xyz', '/shop/cart', '/courses/my-learning', '/e-puja/bookings',
    '/ai-astro', '/astrologer/dashboard', '/live/42', '/notifications']) {
    assert.equal(dispatchFetch({ url: path }), null, `denylisted not intercepted: ${path}`);
}
// Non-GET, Authorization, Inertia XHR, cross-origin: never intercepted.
assert.equal(dispatchFetch({ url: '/astrologers', method: 'POST' }), null, 'POST untouched');
assert.equal(dispatchFetch({ url: '/astrologers', headers: { Authorization: 'Bearer x' } }), null, 'auth header untouched');
assert.equal(dispatchFetch({ url: '/astrologers', mode: 'cors', headers: { 'X-Inertia': 'true' } }), null, 'inertia XHR untouched');
assert.equal(dispatchFetch({ url: 'https://evil.example/astrologers' }), null, 'cross-origin untouched');

// Public page, authenticated response (private/no-store): served, NOT stored.
fetchBehavior = async () => fakeResponse('auth-html', { 'Cache-Control': 'private, no-store' });
let res = await dispatchFetch({ url: '/astrologers' });
assert.equal(res.body, 'auth-html');
await tick();
assert.ok(![...stores.values()].some((m) => [...m.keys()].some((u) => u.endsWith('/astrologers'))),
    'authenticated public page not cached');

// Public page, guest-marked response: stored; offline serves the copy.
fetchBehavior = async () => fakeResponse('guest-html', { 'X-PWA-Cacheable': 'public', 'Cache-Control': 'public, max-age=0, must-revalidate' });
res = await dispatchFetch({ url: '/astrologers' });
assert.equal(res.body, 'guest-html');
await tick();
fetchBehavior = async () => { throw new Error('offline'); };
res = await dispatchFetch({ url: '/astrologers' });
assert.equal(res.body, 'guest-html', 'offline serves guest copy');

// Public page never cached + offline: offline fallback.
res = await dispatchFetch({ url: '/blog' });
assert.equal(res.body, 'shell', 'offline fallback page');

// PURGE_PAGES drops page copies (identity change).
let purgeDone;
handlers.message({ data: { type: 'PURGE_PAGES' }, waitUntil: (p) => { purgeDone = p; } });
await purgeDone;
res = await dispatchFetch({ url: '/astrologers' });
assert.equal(res.body, 'shell', 'purged pages fall back to offline page');

// Static asset: stale-while-revalidate stores hashed bundle.
fetchBehavior = async () => fakeResponse('js-bundle');
res = await dispatchFetch({ url: '/build/assets/app-abc123.js', mode: 'cors' });
assert.equal(res.body, 'js-bundle');
await tick();
fetchBehavior = async () => { throw new Error('offline'); };
res = await dispatchFetch({ url: '/build/assets/app-abc123.js', mode: 'cors' });
assert.equal(res.body, 'js-bundle', 'asset served from cache offline');

// Storage documents are never cached; images are.
assert.equal(dispatchFetch({ url: '/storage/kyc/passport.pdf', mode: 'cors' }), null, 'storage doc untouched');

console.log('sw.js behavior: all assertions passed');
