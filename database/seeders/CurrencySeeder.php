<?php

namespace Database\Seeders;

use App\Modules\Platform\Models\Currency;
use Illuminate\Database\Seeder;

/** NPR is the platform default; amounts elsewhere stay integer minor units. */
class CurrencySeeder extends Seeder
{
    /** code => [name, symbol, exponent, is_default] */
    public const CURRENCIES = [
        'NPR' => ['Nepalese Rupee', 'Rs', 2, true],
        'INR' => ['Indian Rupee', '₹', 2, false],
        'USD' => ['US Dollar', '$', 2, false],
        'EUR' => ['Euro', '€', 2, false],
        'GBP' => ['British Pound', '£', 2, false],
        'AED' => ['UAE Dirham', 'د.إ', 2, false],
        'QAR' => ['Qatari Riyal', 'ر.ق', 2, false],
        'AUD' => ['Australian Dollar', 'A$', 2, false],
        'JPY' => ['Japanese Yen', '¥', 0, false],
    ];

    public function run(): void
    {
        foreach (self::CURRENCIES as $code => [$name, $symbol, $exponent, $isDefault]) {
            Currency::query()->updateOrCreate(
                ['code' => $code],
                [
                    'name' => $name,
                    'symbol' => $symbol,
                    'exponent' => $exponent,
                    'is_active' => true,
                    'is_default' => $isDefault,
                ],
            );
        }
    }
}
