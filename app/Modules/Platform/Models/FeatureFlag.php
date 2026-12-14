<?php

namespace App\Modules\Platform\Models;

use App\Modules\Platform\Services\FeatureFlagService;
use Database\Factories\FeatureFlagFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FeatureFlag extends Model
{
    /** @use HasFactory<FeatureFlagFactory> */
    use HasFactory;

    protected $fillable = ['key', 'name', 'description', 'is_enabled', 'rollout_percentage'];

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean', 'rollout_percentage' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => FeatureFlagService::forgetCache());
        static::deleted(fn () => FeatureFlagService::forgetCache());
    }

    protected static function newFactory(): FeatureFlagFactory
    {
        return FeatureFlagFactory::new();
    }
}
