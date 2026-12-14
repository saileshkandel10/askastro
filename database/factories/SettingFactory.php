<?php

namespace Database\Factories;

use App\Modules\Settings\Models\Setting;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Setting> */
class SettingFactory extends Factory
{
    protected $model = Setting::class;

    public function definition(): array
    {
        return [
            'key' => fake()->unique()->word().'.'.fake()->word(),
            'value' => Setting::encodeValue(fake()->word()),
            'type' => 'string',
            'group' => 'general',
            'description' => fake()->sentence(),
            'label' => fake()->words(2, true),
            'is_public' => false,
            'is_encrypted' => false,
            'sort_order' => 0,
        ];
    }

    public function encrypted(mixed $value = 'secret-value'): static
    {
        return $this->state(fn () => [
            'value' => Setting::encodeValue($value, encrypted: true),
            'is_encrypted' => true,
            'is_public' => false,
        ]);
    }

    public function public(): static
    {
        return $this->state(fn () => ['is_public' => true]);
    }
}
