<?php
/**
 * Phase 11 simple concurrency load test (no k6 dependency).
 *
 * Usage:
 *   php scripts/load-test.php [base_url] [requests] [concurrency]
 *   php scripts/load-test.php http://127.0.0.1:8000 200 10
 *
 * Hits a mix of public pages/APIs with curl_multi and reports status
 * counts + latency percentiles. This measures the *local dev server*
 * only — results say nothing about production capacity until run
 * against production-like infrastructure (see docs/PHASE_11.md).
 */
$base = rtrim($argv[1] ?? 'http://127.0.0.1:8000', '/');
$total = max(1, (int) ($argv[2] ?? 200));
$concurrency = max(1, (int) ($argv[3] ?? 10));
$paths = ['/', '/astrologers', '/shop', '/courses', '/e-puja', '/blog',
    '/api/v1/health', '/manifest.webmanifest', '/horoscope'];

$latencies = [];
$statuses = [];
$errors = 0;
$started = microtime(true);
$issued = 0;

while ($issued < $total) {
    $multi = curl_multi_init();
    $handles = [];
    for ($i = 0; $i < $concurrency && $issued < $total; $i++, $issued++) {
        $ch = curl_init($base.$paths[$issued % count($paths)]);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => ['Accept: text/html'],
        ]);
        curl_multi_add_handle($multi, $ch);
        $handles[] = $ch;
    }
    do {
        curl_multi_exec($multi, $running);
        curl_multi_select($multi, 0.1);
    } while ($running > 0);
    foreach ($handles as $ch) {
        $info = curl_getinfo($ch);
        $statuses[$info['http_code']] = ($statuses[$info['http_code']] ?? 0) + 1;
        if ($info['http_code'] === 0) {
            $errors++;
        }
        $latencies[] = $info['total_time'] * 1000;
        curl_multi_remove_handle($multi, $ch);
        curl_close($ch);
    }
    curl_multi_close($multi);
}

$elapsed = microtime(true) - $started;
sort($latencies);
$pct = fn (float $p) => $latencies[min(count($latencies) - 1, (int) floor($p * count($latencies)))];
printf("base=%s requests=%d concurrency=%d elapsed=%.2fs rps=%.1f errors=%d\n",
    $base, $total, $concurrency, $elapsed, $total / $elapsed, $errors);
printf("statuses=%s\n", json_encode($statuses));
printf("latency_ms p50=%.0f p90=%.0f p99=%.0f max=%.0f\n", $pct(0.5), $pct(0.9), $pct(0.99), max($latencies));
exit($errors > 0 || ($statuses[200] ?? 0) !== $total ? 1 : 0);
