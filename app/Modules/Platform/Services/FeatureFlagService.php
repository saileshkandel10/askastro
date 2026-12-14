<?php

namespace App\Modules\Platform\Services;

use App\Models\User;
use App\Modules\Platform\Models\FeatureFlag;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;

class FeatureFlagService
{
    private const CACHE_KEY = 'askastro.feature_flags.all';

    /**
     * Is a flag enabled? Unknown flags are disabled (ship dark). With a
     * rollout_percentage, enablement is deterministic per user (stable hash
     * of flag key + user id); guests only get 100% rollouts.
     */
    public function enabled(string $key, ?User $user = null): bool
    {
        $flag = $this->all()[$key] ?? null;

        if ($flag === null || ! $flag['is_enabled']) {
            return false;
        }

        $rollout = $flag['rollout_percentage'];

        if ($rollout === null || $rollout >= 100) {
            return true;
        }

        if ($rollout <= 0 || $user === null) {
            return false;
        }

        $bucket = crc32($key.':'.$user->id) % 100;

        return $bucket < $rollout;
    }

    /**
     * @return array<string, array{is_enabled: bool, rollout_percentage: ?int}>
     */
    public function all(): array
    {
        try {
            return Cache::rememberForever(self::CACHE_KEY, function (): array {
                return FeatureFlag::query()->get()
                    ->mapWithKeys(fn (FeatureFlag $f) => [$f->key => [
                        'is_enabled' => (bool) $f->is_enabled,
                        'rollout_percentage' => $f->rollout_percentage === null
                            ? null
                            : (int) $f->rollout_percentage,
                    ]])
                    ->all();
            });
        } catch (QueryException) {
            return [];
        }
    }

    public static function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
