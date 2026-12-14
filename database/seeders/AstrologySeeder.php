<?php

namespace Database\Seeders;

use App\Modules\Settings\Models\Setting;
use App\Modules\Settings\Models\SettingGroup;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Database\Seeder;

/**
 * Phase 5 astrology settings. Idempotent and value-preserving (safe for
 * the Vercel demo entrypoint's migrate --seed on ephemeral SQLite).
 * The external API key seeds as an encrypted empty string — real
 * credentials are entered by an admin, never in code. No horoscope
 * content is seeded: editorial predictions are never fabricated.
 */
class AstrologySeeder extends Seeder
{
    /** key => [value, type, is_encrypted, label, description] */
    public const SETTINGS = [
        'astrology.provider' => ['builtin', 'string', false, 'Astrology provider', 'builtin (built-in engine) or vedicastroapi (external, needs API key).'],
        'astrology.ayanamsa' => ['lahiri', 'string', false, 'Ayanamsa', 'lahiri (default), raman, kp or fagan_bradley.'],
        'astrology.chart_style' => ['north', 'string', false, 'Chart style', 'north (North Indian) or south (South Indian) default chart display.'],
        'astrology.cache_ttl_minutes' => [1440, 'integer', false, 'Calculation cache TTL (minutes)', '0 disables calculation caching.'],
        'astrology.fallback_to_builtin' => [false, 'boolean', false, 'Fallback to built-in engine', 'When the external provider fails, fall back to the built-in engine instead of returning an error.'],
        'astrology.kundli_price_paisa' => [0, 'integer', false, 'Kundli report price (paisa)', '0 = free. Debited from the customer wallet via the ledger.'],
        'astrology.matchmaking_price_paisa' => [0, 'integer', false, 'Matchmaking report price (paisa)', '0 = free. Debited from the customer wallet via the ledger.'],
        'astrology.report_template' => ['standard', 'string', false, 'Report template', 'standard or detailed PDF report template.'],
        'astrology.vedicastroapi_key' => ['', 'string', true, 'VedicAstroAPI key', 'Encrypted at rest; never exposed publicly. Empty = external provider unconfigured.'],
        'astrology.vedicastroapi_base_url' => ['https://api.vedicastroapi.com/v3-json', 'string', false, 'VedicAstroAPI base URL', ''],
    ];

    public function run(): void
    {
        $group = SettingGroup::query()->updateOrCreate(
            ['key' => 'astrology'],
            ['name' => 'Astrology', 'description' => 'Vedic astrology engine: provider, ayanamsa, charts, report pricing.', 'sort_order' => 110],
        );

        $sort = 0;
        foreach (self::SETTINGS as $key => [$value, $type, $isEncrypted, $label, $description]) {
            $sort += 10;
            $setting = Setting::query()->firstOrCreate(
                ['key' => $key],
                [
                    'value' => Setting::encodeValue($value, $isEncrypted),
                    'type' => $type,
                    'group' => 'astrology',
                    'setting_group_id' => $group->id,
                    'is_public' => false,
                    'is_encrypted' => $isEncrypted,
                    'label' => $label,
                    'description' => $description,
                    'sort_order' => $sort,
                ],
            );
            // Refresh metadata only; preserve admin-edited values.
            $setting->fill([
                'type' => $type,
                'group' => 'astrology',
                'setting_group_id' => $group->id,
                'is_encrypted' => $isEncrypted,
                'label' => $label,
                'description' => $description,
                'sort_order' => $sort,
            ])->save();
        }

        app(SettingsService::class)->forgetCache();
    }
}
