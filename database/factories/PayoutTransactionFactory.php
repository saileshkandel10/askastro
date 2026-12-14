<?php
namespace Database\Factories;
use App\Modules\Finance\Models\PayoutTransaction;
use Illuminate\Database\Eloquent\Factories\Factory;
/** @extends Factory<PayoutTransaction> */
class PayoutTransactionFactory extends Factory {
    protected $model = PayoutTransaction::class;
    public function definition(): array { return []; }
}
