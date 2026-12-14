<?php
namespace Database\Factories;
use App\Modules\Finance\Models\CurrencyExchangeRate;
use Illuminate\Database\Eloquent\Factories\Factory;
/** @extends Factory<CurrencyExchangeRate> */
class CurrencyExchangeRateFactory extends Factory {
    protected $model = CurrencyExchangeRate::class;
    public function definition(): array { return ['base_currency' => 'USD', 'quote_currency' => 'NPR', 'rate' => '133.50', 'effective_at' => now(), 'source' => 'factory']; }
}
