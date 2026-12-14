<?php
namespace Database\Factories;
use App\Modules\Finance\Models\CommissionRule;
use Illuminate\Database\Eloquent\Factories\Factory;
/** @extends Factory<CommissionRule> */
class CommissionRuleFactory extends Factory {
    protected $model = CommissionRule::class;
    public function definition(): array { return ['name' => fake()->words(2, true), 'scope' => 'global', 'percent_bps' => 2000, 'is_active' => true]; }
}
