<?php

namespace Database\Factories;

use App\Modules\Platform\Models\Country;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Country> */
class CountryFactory extends Factory
{
    protected $model = Country::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->country(),
            'iso2' => fake()->unique()->countryCode(),
            'iso3' => fake()->unique()->countryISOAlpha3(),
            'phone_code' => '+'.fake()->numberBetween(1, 999),
            'currency_code' => fake()->currencyCode(),
            'is_active' => true,
            'sort_order' => fake()->numberBetween(0, 100),
        ];
    }
}
