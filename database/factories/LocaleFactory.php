<?php

namespace Database\Factories;

use App\Modules\Platform\Models\Locale;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Locale> */
class LocaleFactory extends Factory
{
    protected $model = Locale::class;

    public function definition(): array
    {
        return [
            'code' => fake()->unique()->languageCode(),
            'name' => fake()->word(),
            'native_name' => fake()->word(),
            'direction' => 'ltr',
            'is_active' => true,
            'is_default' => false,
            'sort_order' => fake()->numberBetween(0, 100),
        ];
    }
}
