<?php

namespace Database\Factories;

use App\Modules\Platform\Models\FeatureFlag;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<FeatureFlag> */
class FeatureFlagFactory extends Factory
{
    protected $model = FeatureFlag::class;

    public function definition(): array
    {
        $key = fake()->unique()->slug(2, '_');

        return [
            'key' => $key,
            'name' => Str::headline($key),
            'description' => fake()->sentence(),
            'is_enabled' => false,
            'rollout_percentage' => null,
        ];
    }

    public function enabled(?int $rolloutPercentage = null): static
    {
        return $this->state(fn () => [
            'is_enabled' => true,
            'rollout_percentage' => $rolloutPercentage,
        ]);
    }
}
