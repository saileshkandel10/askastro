<?php
namespace Database\Factories;
use App\Modules\Finance\Models\CoinPackage;
use Illuminate\Database\Eloquent\Factories\Factory;
/** @extends Factory<CoinPackage> */
class CoinPackageFactory extends Factory {
    protected $model = CoinPackage::class;
    public function definition(): array { return ['slug' => fake()->unique()->slug(), 'name_en' => fake()->word(), 'price_paisa' => 10000, 'currency' => 'NPR', 'coins' => 100, 'bonus_coins' => 0, 'is_active' => true]; }
}
