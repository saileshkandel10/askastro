<?php

use App\Models\User;
use App\Modules\Platform\Services\FeatureFlagService;

if (! function_exists('feature_enabled')) {
    /**
     * Server-side feature flag check (see FeatureFlagService). Unknown or
     * disabled flags return false so unfinished modules ship dark.
     */
    function feature_enabled(string $key, ?User $user = null): bool
    {
        return app(FeatureFlagService::class)->enabled($key, $user);
    }
}
