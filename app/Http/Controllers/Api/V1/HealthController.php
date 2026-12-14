<?php

namespace App\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

class HealthController extends ApiController
{
    public function __invoke(): JsonResponse
    {
        $database = 'ok';
        try {
            DB::connection()->getPdo();
        } catch (Throwable) {
            $database = 'unavailable';
        }

        $redis = 'ok';
        try {
            Redis::connection()->ping();
        } catch (Throwable) {
            $redis = 'unavailable';
        }

        $healthy = $database === 'ok';

        return $this->success([
            'status' => $healthy ? 'ok' : 'degraded',
            'app' => config('app.name'),
            'version' => 'v1',
            'database' => $database,
            'redis' => $redis,
            'timestamp' => now()->toIso8601String(),
        ], status: $healthy ? 200 : 503);
    }
}
