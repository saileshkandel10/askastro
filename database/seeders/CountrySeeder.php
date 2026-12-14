<?php

namespace Database\Seeders;

use App\Modules\Platform\Models\Country;
use Illuminate\Database\Seeder;

/** Nepal first, then the main diaspora / international markets. Idempotent. */
class CountrySeeder extends Seeder
{
    /** iso2 => [name, iso3, phone_code, currency_code] */
    public const COUNTRIES = [
        'NP' => ['Nepal', 'NPL', '+977', 'NPR'],
        'IN' => ['India', 'IND', '+91', 'INR'],
        'US' => ['United States', 'USA', '+1', 'USD'],
        'GB' => ['United Kingdom', 'GBR', '+44', 'GBP'],
        'AU' => ['Australia', 'AUS', '+61', 'AUD'],
        'AE' => ['United Arab Emirates', 'ARE', '+971', 'AED'],
        'QA' => ['Qatar', 'QAT', '+974', 'QAR'],
        'SA' => ['Saudi Arabia', 'SAU', '+966', 'SAR'],
        'MY' => ['Malaysia', 'MYS', '+60', 'MYR'],
        'JP' => ['Japan', 'JPN', '+81', 'JPY'],
        'KR' => ['South Korea', 'KOR', '+82', 'KRW'],
        'CA' => ['Canada', 'CAN', '+1', 'CAD'],
        'DE' => ['Germany', 'DEU', '+49', 'EUR'],
        'FR' => ['France', 'FRA', '+33', 'EUR'],
        'IT' => ['Italy', 'ITA', '+39', 'EUR'],
        'ES' => ['Spain', 'ESP', '+34', 'EUR'],
        'NL' => ['Netherlands', 'NLD', '+31', 'EUR'],
        'CH' => ['Switzerland', 'CHE', '+41', 'CHF'],
        'SG' => ['Singapore', 'SGP', '+65', 'SGD'],
        'HK' => ['Hong Kong', 'HKG', '+852', 'HKD'],
        'TH' => ['Thailand', 'THA', '+66', 'THB'],
        'BD' => ['Bangladesh', 'BGD', '+880', 'BDT'],
        'LK' => ['Sri Lanka', 'LKA', '+94', 'LKR'],
        'PK' => ['Pakistan', 'PAK', '+92', 'PKR'],
        'BT' => ['Bhutan', 'BTN', '+975', 'BTN'],
        'NZ' => ['New Zealand', 'NZL', '+64', 'NZD'],
        'IE' => ['Ireland', 'IRL', '+353', 'EUR'],
        'PT' => ['Portugal', 'PRT', '+351', 'EUR'],
    ];

    public function run(): void
    {
        $sort = 0;
        foreach (self::COUNTRIES as $iso2 => [$name, $iso3, $phoneCode, $currency]) {
            Country::query()->updateOrCreate(
                ['iso2' => $iso2],
                [
                    'name' => $name,
                    'iso3' => $iso3,
                    'phone_code' => $phoneCode,
                    'currency_code' => $currency,
                    'is_active' => true,
                    'sort_order' => ++$sort,
                ],
            );
        }
    }
}
