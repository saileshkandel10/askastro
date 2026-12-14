<?php
namespace Database\Factories;
use App\Modules\Finance\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;
/** @extends Factory<Payment> */
class PaymentFactory extends Factory {
    protected $model = Payment::class;
    public function definition(): array { return ['uuid' => fake()->uuid(), 'user_id' => \App\Models\User::factory(), 'provider' => 'manual', 'purpose' => 'wallet_recharge', 'amount_paisa' => 50000, 'currency' => 'NPR', 'status' => 'pending', 'idempotency_key' => fake()->unique()->uuid()]; }
}
