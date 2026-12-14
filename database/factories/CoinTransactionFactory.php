<?php
namespace Database\Factories;
use App\Modules\Finance\Models\CoinTransaction;
use Illuminate\Database\Eloquent\Factories\Factory;
/** @extends Factory<CoinTransaction> */
class CoinTransactionFactory extends Factory {
    protected $model = CoinTransaction::class;
    public function definition(): array { return []; }
}
