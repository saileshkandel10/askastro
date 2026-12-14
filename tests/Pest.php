<?php

use App\Modules\Platform\Models\FeatureFlag;
use App\Modules\Platform\Services\FeatureFlagService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class)
    ->beforeEach(function () {
        $this->withoutVite();
        $this->seed([RolePermissionSeeder::class, SettingSeeder::class]);
    })
    ->in('Feature');

/** Enable a feature flag row and bust its cache (Stage 2 tests). */
function enableFlag(string $key): void
{
    FeatureFlag::query()->updateOrCreate(
        ['key' => $key],
        ['name' => $key, 'is_enabled' => true, 'rollout_percentage' => null],
    );
    FeatureFlagService::forgetCache();
}
