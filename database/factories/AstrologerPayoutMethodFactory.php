<?php
namespace Database\Factories;
use App\Modules\Finance\Models\AstrologerPayoutMethod;
use Illuminate\Database\Eloquent\Factories\Factory;
/** @extends Factory<AstrologerPayoutMethod> */
class AstrologerPayoutMethodFactory extends Factory {
    protected $model = AstrologerPayoutMethod::class;
    public function definition(): array { return ['user_id' => \App\Models\User::factory(), 'type' => 'bank', 'account_name' => fake()->name(), 'account_number' => '1234567890', 'is_active' => true]; }
}
