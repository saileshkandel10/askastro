<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Finance\Models\Wallet;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Wallet> */
class WalletFactory extends Factory
{
    protected $model = Wallet::class;

    public function definition(): array
    {
        return ['uuid' => fake()->uuid(), 'user_id' => User::factory(), 'type' => 'customer', 'currency' => 'NPR', 'status' => 'active'];
    }
}
