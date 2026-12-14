<?php

namespace Database\Seeders;

use App\Modules\Astrologers\Models\PricingRule;
use App\Modules\Astrologers\Models\Specialization;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Database\Seeder;

/**
 * Phase 2 reference data: specializations (en/ne/hi) and default pricing
 * rules. Idempotent; preserves admin edits. Deliberately seeds NO
 * astrologer profiles — the public marketplace must never contain fake
 * listings. Use factories / a local demo seeder for preview data.
 */
class MarketplaceSeeder extends Seeder
{
    /** slug => [en, ne, hi, icon] */
    public const SPECIALIZATIONS = [
        'vedic-astrology' => ['Vedic Astrology', 'वैदिक ज्योतिष', 'वैदिक ज्योतिष', 'sparkles'],
        'kundli' => ['Kundli / Birth Chart', 'कुण्डली / जन्म कुण्डली', 'कुंडली / जन्म कुंडली', 'scroll-text'],
        'marriage-matchmaking' => ['Marriage & Matchmaking', 'विवाह तथा मिलान', 'विवाह और मिलान', 'heart-handshake'],
        'career' => ['Career', 'पेशा / करियर', 'करियर', 'briefcase'],
        'finance' => ['Finance & Wealth', 'आर्थिक / धन', 'वित्त और धन', 'coins'],
        'health' => ['Health', 'स्वास्थ्य', 'स्वास्थ्य', 'heart-pulse'],
        'vastu' => ['Vastu', 'वास्तु', 'वास्तु', 'home'],
        'numerology' => ['Numerology', 'अङ्क ज्योतिष', 'अंक ज्योतिष', 'hash'],
        'palmistry' => ['Palmistry', 'हस्तरेखा', 'हस्तरेखा', 'hand'],
        'horoscope' => ['Horoscope', 'राशिफल', 'राशिफल', 'sun'],
        'muhurat' => ['Muhurat', 'मुहूर्त', 'मुहूर्त', 'calendar-clock'],
        'remedies' => ['Remedies', 'उपाय', 'उपाय', 'gem'],
    ];

    public function run(): void
    {
        $sort = 0;
        foreach (self::SPECIALIZATIONS as $slug => [$en, $ne, $hi, $icon]) {
            $sort += 10;
            Specialization::query()->firstOrCreate(
                ['slug' => $slug],
                ['name_en' => $en, 'name_ne' => $ne, 'name_hi' => $hi,
                    'icon' => $icon, 'sort_order' => $sort, 'is_active' => true],
            );
        }

        $settings = app(SettingsService::class);
        $defaults = [
            'chat' => (int) $settings->get('pricing.default_chat_paisa', 2000),
            'audio' => (int) $settings->get('pricing.default_audio_paisa', 3000),
            'video' => (int) $settings->get('pricing.default_video_paisa', 4000),
        ];

        // Global default (any service) = chat rate; service rules refine it.
        PricingRule::query()->firstOrCreate(
            ['scope' => 'global', 'service' => null, 'currency' => 'NPR'],
            ['rate_paisa' => $defaults['chat'], 'priority' => 0, 'is_active' => true,
                'name' => 'Global default rate'],
        );
        foreach ($defaults as $service => $rate) {
            PricingRule::query()->firstOrCreate(
                ['scope' => 'service', 'service' => $service, 'currency' => 'NPR'],
                ['rate_paisa' => $rate, 'priority' => 0, 'is_active' => true,
                    'name' => 'Default '.ucfirst($service).' rate'],
            );
        }
    }
}
