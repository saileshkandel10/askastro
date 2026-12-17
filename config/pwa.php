<?php

/*
 * Phase 11 PWA cache policy. These lists MUST mirror public/sw.js
 * (asserted by tests/Feature/Phase11). The SecurityHeaders middleware
 * marks a response `X-PWA-Cacheable: public` only for guest GETs on
 * public_pages/public_exact that are not denylisted; authenticated
 * responses are `Cache-Control: private, no-store`. The service worker
 * independently enforces the same denylist, so a server mistake alone
 * cannot put private pages in the cache.
 */
return [
    'version' => 'v2',

    'denylist' => [
        '/api', '/admin', '/dashboard', '/wallet', '/consultations',
        '/astrologer', '/profile', '/notifications', '/support',
        '/referrals', '/membership', '/login', '/register',
        '/forgot-password', '/reset-password', '/email', '/auth',
        '/payments', '/broadcasting', '/horizon', '/ai-astro',
        '/kundli', '/matchmaking', '/birth-profiles', '/favorites',
        '/gifts/history', '/live', '/stories/manage',
        '/e-puja/bookings', '/e-puja/provider', '/shop/cart',
        '/shop/checkout', '/shop/orders', '/shop/vendor',
        '/shop/wishlist', '/courses/my-learning', '/courses/learn',
        '/courses/instructor', '/courses/lessons',
    ],

    'public_pages' => [
        '/astrologers', '/panchang', '/muhurat', '/horoscope',
        '/e-puja', '/shop', '/courses', '/blog', '/about', '/contact',
        '/faq', '/terms', '/privacy', '/refund-policy', '/disclaimer',
        '/pages', '/gifts',
    ],

    // Exact paths that are public even though a denylist prefix would
    // otherwise match their sub-paths.
    'public_exact' => ['/', '/live', '/stories'],
];
