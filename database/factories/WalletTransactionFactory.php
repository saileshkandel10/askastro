<?php
namespace Database\Factories;
use App\Modules\Finance\Models\WalletTransaction;
use Illuminate\Database\Eloquent\Factories\Factory;
/** @extends Factory<WalletTransaction> */
class WalletTransactionFactory extends Factory {
    protected $model = WalletTransaction::class;
    public function definition(): array { return []; }
}
