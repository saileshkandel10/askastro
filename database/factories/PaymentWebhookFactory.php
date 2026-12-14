<?php
namespace Database\Factories;
use App\Modules\Finance\Models\PaymentWebhook;
use Illuminate\Database\Eloquent\Factories\Factory;
/** @extends Factory<PaymentWebhook> */
class PaymentWebhookFactory extends Factory {
    protected $model = PaymentWebhook::class;
    public function definition(): array { return []; }
}
