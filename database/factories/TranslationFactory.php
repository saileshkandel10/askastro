<?php

namespace Database\Factories;

use App\Modules\Localization\Models\Translation;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Translation> */
class TranslationFactory extends Factory
{
    protected $model = Translation::class;

    public function definition(): array
    {
        return [
            'locale' => 'en',
            'group' => 'app',
            'key' => fake()->unique()->slug(2, '_'),
            'value' => fake()->sentence(),
        ];
    }
}
