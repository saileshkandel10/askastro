<?php

namespace Database\Factories;

use App\Modules\Settings\Models\SettingGroup;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<SettingGroup> */
class SettingGroupFactory extends Factory
{
    protected $model = SettingGroup::class;

    public function definition(): array
    {
        $key = fake()->unique()->word();

        return [
            'key' => $key,
            'name' => Str::headline($key),
            'description' => fake()->sentence(),
            'sort_order' => fake()->numberBetween(0, 100),
        ];
    }
}
