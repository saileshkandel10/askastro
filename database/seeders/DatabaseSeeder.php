<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * All seeders are idempotent (updateOrCreate / firstOrCreate by natural
 * key) and preserve admin-edited values, so `php artisan db:seed` is safe
 * to re-run in any environment.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
            CountrySeeder::class,
            CurrencySeeder::class,
            LocaleSeeder::class,
            SettingSeeder::class,
            FeatureFlagSeeder::class,
            NotificationTemplateSeeder::class,
            MarketplaceSeeder::class,
            FinanceSeeder::class,
            ConsultationSeeder::class,
            AstrologySeeder::class,
            AiSeeder::class,
            LiveSeeder::class,
            StoriesSeeder::class,
            PujaSeeder::class,
            ShopSeeder::class,
            CoursesSeeder::class,
            Phase10Seeder::class,
            Phase11Seeder::class,
            Phase12Seeder::class,
        ]);
    }
}
