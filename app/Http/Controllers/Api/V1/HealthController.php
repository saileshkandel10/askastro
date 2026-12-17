<?php

namespace App\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Phase 11 expanded health: database, redis (when a driver depends on
 * it), cache round-trip, queue backlog/failed counts, storage
 * writability. Statuses and counts only — never hosts, credentials or
 * exception messages. `ok` requires the database; a required-but-down
 * Redis degrades (503) because sessions/queues would fail.
 */
class HealthController extends ApiController
{
    public function __invoke(): JsonResponse
    {
        $database = 'ok';
        try {
            DB::connection()->getPdo();
            DB::select('select 1');
        } catch (Throwable) {
            $database = 'unavailable';
        }

        $redisRequired = in_array('redis', [
            config('cache.default'), config('queue.default'), config('session.driver'),
        ], true) || config('broadcasting.default') === 'reverb';
        $redis = $redisRequired ? 'ok' : 'not_required';
        if ($redisRequired) {
            try {
                Redis::connection()->ping();
            } catch (Throwable) {
                $redis = 'unavailable';
            }
        }

        $cache = 'ok';
        try {
            $key = 'health:probe:'.uniqid('', true);
            Cache::put($key, '1', 10);
            if (Cache::get($key) !== '1') {
                $cache = 'unavailable';
            }
            Cache::forget($key);
        } catch (Throwable) {
            $cache = 'unavailable';
        }

        $queue = ['connection' => (string) config('queue.default'), 'pending' => null, 'failed' => null];
        try {
            if (Schema::hasTable('jobs')) {
                $queue['pending'] = (int) DB::table('jobs')->count();
            }
            if (Schema::hasTable('failed_jobs')) {
                $queue['failed'] = (int) DB::table('failed_jobs')->count();
            }
        } catch (Throwable) {
            // Counts are best-effort; database status already reports.
        }

        $storage = is_writable(storage_path('app')) && is_writable(storage_path('logs')) ? 'ok' : 'unavailable';

        $healthy = $database === 'ok' && $redis !== 'unavailable' && $cache === 'ok' && $storage === 'ok';

        return $this->success([
            'status' => $healthy ? 'ok' : 'degraded',
            'app' => config('app.name'),
            'version' => 'v1',
            'database' => $database,
            'redis' => $redis,
            'cache' => $cache,
            'queue' => $queue,
            'storage' => $storage,
            'timestamp' => now()->toIso8601String(),
        ], status: $healthy ? 200 : 503);
    }
}
