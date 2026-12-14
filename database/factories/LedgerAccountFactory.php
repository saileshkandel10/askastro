<?php
namespace Database\Factories;
use App\Modules\Finance\Models\LedgerAccount;
use Illuminate\Database\Eloquent\Factories\Factory;
/** @extends Factory<LedgerAccount> */
class LedgerAccountFactory extends Factory {
    protected $model = LedgerAccount::class;
    public function definition(): array { return ['code' => (string) fake()->unique()->numberBetween(1000, 9999), 'name' => fake()->words(2, true), 'type' => 'asset', 'currency' => 'NPR', 'normal_balance' => 'debit']; }
}
