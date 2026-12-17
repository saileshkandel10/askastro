// AstroShop helpers: JSON posts (web envelope) + gateway initiation handoff.
export async function shopPost(url, data = {}, method = 'POST') {
    const xsrf = document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='));
    const response = await fetch(url, {
        method,
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(xsrf ? { 'X-XSRF-TOKEN': decodeURIComponent(xsrf.split('=')[1]) } : {}),
        },
        body: JSON.stringify(data),
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok || payload.success === false) {
        throw new Error(payload?.error?.message || payload?.message || 'Request failed');
    }
    return payload.data;
}

/** Hand off to the payment provider exactly like the wallet flow. */
export function submitInitiation(initiation, fallbackUrl) {
    if (!initiation || initiation.type === 'manual' || !initiation.url) {
        window.location.href = fallbackUrl;
        return;
    }
    if (initiation.type === 'form') {
        const form = document.createElement('form');
        form.method = initiation.method || 'POST';
        form.action = initiation.url;
        Object.entries(initiation.fields || {}).forEach(([name, value]) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = value;
            form.appendChild(input);
        });
        document.body.appendChild(form);
        form.submit();
        return;
    }
    window.location.href = initiation.url;
}
