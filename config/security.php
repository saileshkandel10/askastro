<?php

/*
 * Phase 11 security configuration (env-driven; admin-editable settings
 * in the `security` group take precedence where noted).
 */
return [
    // Content-Security-Policy mode: report-only (default, safe rollout),
    // enforcing, or off. Switch to enforcing only after checking
    // report-uri/collector output on staging — Agora/Reverb/YouTube/
    // Vimeo embeds are allowlisted below, payment gateways are form
    // posts/redirects (form-action https:).
    'csp_mode' => env('CSP_MODE', 'report-only'),
    'csp_report_uri' => env('CSP_REPORT_URI'),

    // Extra connect-src origins (comma separated), e.g. the production
    // Reverb wss:// host when it is not same-origin.
    'csp_connect_extra' => env('CSP_CONNECT_EXTRA', ''),

    // HSTS is only sent over HTTPS; enable once TLS is confirmed.
    'hsts' => env('SECURITY_HSTS', true),

    // MFA (TOTP): when true, super_admin/admin users without a confirmed
    // authenticator are redirected to enrollment before /admin (web) and
    // blocked with 403 on the admin API. Admin-editable setting
    // `security.mfa_enforce_privileged` overrides this default.
    'mfa_enforce_privileged' => env('MFA_ENFORCE_PRIVILEGED', false),
    'mfa_issuer' => env('MFA_ISSUER', 'ASK ASTRO'),
];
