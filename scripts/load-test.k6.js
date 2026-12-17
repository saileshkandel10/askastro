// ASK ASTRO k6 load test (alternative to scripts/load-test.php).
// Usage: BASE_URL=https://staging.example k6 run scripts/load-test.k6.js
// Run against staging/production-like infra only; never load-test a
// shared preview. Thresholds are starting points, tune from real data.
import http from 'k6/http';
import { check, sleep } from 'k6';

export const options = {
    stages: [
        { duration: '1m', target: 20 },
        { duration: '3m', target: 50 },
        { duration: '1m', target: 0 },
    ],
    thresholds: {
        http_req_failed: ['rate<0.01'],
        http_req_duration: ['p(95)<800'],
    },
};

const BASE = __ENV.BASE_URL || 'http://127.0.0.1:8000';
const PATHS = ['/', '/astrologers', '/shop', '/courses', '/e-puja', '/blog', '/api/v1/health'];

export default function () {
    const path = PATHS[Math.floor(Math.random() * PATHS.length)];
    const res = http.get(`${BASE}${path}`);
    check(res, { 'status 200': (r) => r.status === 200 });
    sleep(1);
}
