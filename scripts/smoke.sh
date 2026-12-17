#!/usr/bin/env bash
# ASK ASTRO smoke test: key public pages/APIs/PWA assets must respond.
# Usage: BASE_URL=https://your-domain scripts/smoke.sh
set -uo pipefail

BASE_URL="${BASE_URL:-http://127.0.0.1:8000}"
FAIL=0

check() {
    local path="$1" expect="${2:-200}"
    local code
    code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 15 "$BASE_URL$path")"
    if [ "$code" = "$expect" ]; then
        echo "OK   $code $path"
    else
        echo "FAIL $code (expected $expect) $path"
        FAIL=1
    fi
}

for path in / /astrologers /panchang /horoscope /e-puja /shop /courses \
            /blog /membership /live /login /manifest.webmanifest \
            /offline.html /sw.js /icons/icon-192.png \
            /icons/icon-maskable-512.png /icons/apple-touch-icon.png \
            /sitemap.xml /robots.txt /api/v1/health; do
    check "$path" 200
done

# Private areas must not be public.
check /wallet 302
check /admin 302
check /dashboard 302

# Health payload must report ok (not merely HTTP 200 from a proxy).
if curl -s --max-time 15 "$BASE_URL/api/v1/health" | grep -q '"status":"ok"'; then
    echo "OK   health status ok"
else
    echo "FAIL health status not ok"
    FAIL=1
fi

# Manifest must be installable-shaped.
if curl -s --max-time 15 "$BASE_URL/manifest.webmanifest" | grep -q '"display":"standalone"'; then
    echo "OK   manifest standalone"
else
    echo "FAIL manifest display"
    FAIL=1
fi

exit "$FAIL"
