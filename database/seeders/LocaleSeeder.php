<?php

namespace Database\Seeders;

use App\Modules\Platform\Models\Locale;
use Illuminate\Database\Seeder;

class LocaleSeeder extends Seeder
{
    /** code => [name, native_name, is_default, sort_order] */
    public const LOCALES = [
        'en' => ['English', 'English', true, 1],
        'ne' => ['Nepali', 'नेपाली', false, 2],
        'hi' => ['Hindi', 'हिन्दी', false, 3],
    ];

    public function run(): void
    {
        foreach (self::LOCALES as $code => [$name, $nativeName, $isDefault, $sort]) {
            Locale::query()->updateOrCreate(
                ['code' => $code],
                [
                    'name' => $name,
                    'native_name' => $nativeName,
                    'direction' => 'ltr',
                    'is_active' => true,
                    'is_default' => $isDefault,
                    'sort_order' => $sort,
                ],
            );
        }
    }
}
