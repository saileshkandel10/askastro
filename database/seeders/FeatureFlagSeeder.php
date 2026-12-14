<?php

namespace Database\Seeders;

use App\Modules\Platform\Models\FeatureFlag;
use App\Modules\Platform\Services\FeatureFlagService;
use Illuminate\Database\Seeder;

/**
 * Every flag ships disabled: the owning module/provider is not live yet, so
 * routes and UI must stay dark (no fake integrations). Re-seeding preserves
 * an admin's is_enabled / rollout_percentage choices.
 */
class FeatureFlagSeeder extends Seeder
{
    /** key => [name, description] */
    public const FLAGS = [
        'ai_astrology' => ['AI Astrology', 'AI astrology chat (provider not configured yet).'],
        'live_streaming' => ['Live Streaming', 'Astrologer live sessions (provider not configured yet).'],
        'e_puja' => ['e-Puja', 'Online puja booking catalogue.'],
        'astro_shop' => ['AstroShop', 'AstroShop product catalogue and orders.'],
        'courses' => ['Courses', 'Online astrology courses.'],
        'otp_login' => ['OTP Login', 'Phone OTP login (SMS provider not configured yet).'],
        'social_login' => ['Social Login', 'Google/Facebook/Apple sign-in (providers not configured yet).'],
        'email_verification_required' => ['Email Verification Required', 'Require verified email before using the platform.'],
    ];

    public function run(): void
    {
        foreach (self::FLAGS as $key => [$name, $description]) {
            $flag = FeatureFlag::query()->firstOrCreate(
                ['key' => $key],
                ['name' => $name, 'description' => $description, 'is_enabled' => false],
            );
            $flag->fill(['name' => $name, 'description' => $description])->save();
        }

        FeatureFlagService::forgetCache();
    }
}
