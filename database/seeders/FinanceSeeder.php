<?php

namespace Database\Seeders;

use App\Modules\Finance\Models\CoinPackage;
use App\Modules\Finance\Models\CommissionRule;
use App\Modules\Finance\Models\LedgerAccount;
use App\Modules\Notifications\Models\NotificationTemplate;
use App\Modules\Settings\Models\Setting;
use App\Modules\Settings\Models\SettingGroup;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Database\Seeder;

/**
 * Phase 3 finance seed: chart of accounts, coin packages, default
 * commission rule, finance/payment settings (credentials encrypted,
 * providers disabled by default; public sandbox merchants prefilled for
 * eSewa/FonePay and clearly labelled), finance notification templates.
 * Idempotent and value-preserving for settings.
 */
class FinanceSeeder extends Seeder
{
    public const ACCOUNTS = [
        ['1000', 'Payment clearing', 'asset', 'debit'],
        ['1010', 'Bank', 'asset', 'debit'],
        ['2000', 'Customer wallet liability', 'liability', 'credit'],
        ['2010', 'Astrologer payable', 'liability', 'credit'],
        ['2020', 'Promotional credits liability', 'liability', 'credit'],
        ['2040', 'Coin liability', 'liability', 'credit'],
        ['2100', 'Refunds payable', 'liability', 'credit'],
        ['4000', 'Platform commission revenue', 'revenue', 'credit'],
        ['4020', 'Platform service revenue (reports)', 'revenue', 'credit'],
        ['5000', 'Promotional expense', 'expense', 'debit'],
        ['5010', 'Payment provider fees', 'expense', 'debit'],
        ['5030', 'Wallet adjustment expense', 'expense', 'debit'],
    ];

    public function run(): void
    {
        foreach (self::ACCOUNTS as [$code, $name, $type, $normal]) {
            LedgerAccount::query()->updateOrCreate(
                ['code' => $code],
                ['name' => $name, 'type' => $type, 'currency' => 'NPR', 'normal_balance' => $normal, 'is_system' => true, 'is_active' => true],
            );
        }

        foreach ([
            ['starter', 'Starter', 'सुरु', 'स्टार्टर', 9900, 100, 0, 10],
            ['popular', 'Popular', 'लोकप्रिय', 'लोकप्रिय', 49900, 500, 50, 20],
            ['premium', 'Premium', 'प्रिमियम', 'प्रीमियम', 99900, 1000, 200, 30],
        ] as [$slug, $en, $ne, $hi, $price, $coins, $bonus, $sort]) {
            CoinPackage::query()->firstOrCreate(
                ['slug' => $slug],
                ['name_en' => $en, 'name_ne' => $ne, 'name_hi' => $hi, 'price_paisa' => $price, 'currency' => 'NPR', 'coins' => $coins, 'bonus_coins' => $bonus, 'is_active' => true, 'sort_order' => $sort],
            );
        }

        CommissionRule::query()->firstOrCreate(
            ['scope' => 'global', 'name' => 'Global default commission'],
            ['percent_bps' => 2000, 'priority' => 0, 'is_active' => true],
        );

        $this->seedSettings();
        $this->seedTemplates();
        app(SettingsService::class)->forgetCache();
    }

    private function seedSettings(): void
    {
        $groups = [];
        foreach ([
            'finance' => ['Finance', 'Wallet, settlement and withdrawal configuration.', 110],
            'payments' => ['Payments', 'Payment provider configuration. Credentials are encrypted; sandbox defaults are public test merchants only.', 120],
        ] as $key => [$name, $desc, $sort]) {
            $groups[$key] = SettingGroup::query()->updateOrCreate(['key' => $key], ['name' => $name, 'description' => $desc, 'sort_order' => $sort]);
        }

        // key => [value, group, type, is_public, is_encrypted, label]
        $settings = [
            'finance.coin_value_paisa' => [100, 'finance', 'integer', true, false, 'Coin value (paisa per coin)'],
            'finance.promo_first' => [true, 'finance', 'boolean', false, false, 'Spend promotional credits first'],
            'finance.settlement_days' => [3, 'finance', 'integer', false, false, 'Earnings settlement days (pending to available)'],
            'finance.hold_expiry_minutes' => [1440, 'finance', 'integer', false, false, 'Wallet hold expiry (minutes)'],
            'finance.payment_expiry_minutes' => [30, 'finance', 'integer', false, false, 'Payment expiry (minutes)'],
            'finance.min_recharge_paisa' => [1000, 'finance', 'integer', true, false, 'Minimum recharge (paisa)'],
            'finance.max_recharge_paisa' => [10000000, 'finance', 'integer', true, false, 'Maximum recharge (paisa)'],
            'finance.min_withdrawal_paisa' => [50000, 'finance', 'integer', true, false, 'Minimum withdrawal (paisa)'],
            'finance.invoice_prefix' => ['AA', 'finance', 'string', false, false, 'Invoice number prefix'],

            'finance.provider.esewa.enabled' => [false, 'payments', 'boolean', false, false, 'eSewa enabled'],
            'finance.provider.esewa.environment' => ['sandbox', 'payments', 'string', false, false, 'eSewa environment (sandbox|production)'],
            'finance.provider.esewa.product_code' => ['EPAYTEST', 'payments', 'string', false, false, 'eSewa product code (EPAYTEST = public sandbox)'],
            'finance.provider.esewa.secret_key' => ['8gBm/:&EnhH.1/q', 'payments', 'string', false, true, 'eSewa secret key (prefilled value is the public UAT secret)'],

            'finance.provider.khalti.enabled' => [false, 'payments', 'boolean', false, false, 'Khalti enabled'],
            'finance.provider.khalti.environment' => ['sandbox', 'payments', 'string', false, false, 'Khalti environment (sandbox|production)'],
            'finance.provider.khalti.secret_key' => ['', 'payments', 'string', false, true, 'Khalti secret key (from test-admin.khalti.com for sandbox)'],

            'finance.provider.fonepay.enabled' => [false, 'payments', 'boolean', false, false, 'FonePay enabled'],
            'finance.provider.fonepay.environment' => ['sandbox', 'payments', 'string', false, false, 'FonePay environment (sandbox|production)'],
            'finance.provider.fonepay.pid' => ['NBQM', 'payments', 'string', false, false, 'FonePay PID (NBQM = public dev merchant)'],
            'finance.provider.fonepay.secret_key' => ['a7e3512f5032480a83137793cb2021dc', 'payments', 'string', false, true, 'FonePay secret key (prefilled value is the public dev secret)'],
            'finance.provider.fonepay.username' => ['', 'payments', 'string', false, false, 'FonePay panel username (txn verification)'],
            'finance.provider.fonepay.password' => ['', 'payments', 'string', false, true, 'FonePay panel password (txn verification)'],
            'finance.provider.fonepay.verification_url' => ['', 'payments', 'string', false, false, 'FonePay txnVerification URL (issued at onboarding)'],

            'finance.provider.connectips.enabled' => [false, 'payments', 'boolean', false, false, 'connectIPS enabled'],
            'finance.provider.connectips.environment' => ['sandbox', 'payments', 'string', false, false, 'connectIPS environment (sandbox|production)'],
            'finance.provider.connectips.merchant_id' => ['', 'payments', 'string', false, false, 'connectIPS merchant ID'],
            'finance.provider.connectips.app_id' => ['', 'payments', 'string', false, false, 'connectIPS app ID'],
            'finance.provider.connectips.app_name' => ['ASK ASTRO', 'payments', 'string', false, false, 'connectIPS app name'],
            'finance.provider.connectips.app_password' => ['', 'payments', 'string', false, true, 'connectIPS app password'],

            'finance.provider.manual.enabled' => [true, 'payments', 'boolean', false, false, 'Manual bank transfer enabled'],
            'finance.provider.manual.bank_name' => ['', 'payments', 'string', true, false, 'Manual transfer bank name'],
            'finance.provider.manual.account_name' => ['', 'payments', 'string', true, false, 'Manual transfer account name'],
            'finance.provider.manual.account_number' => ['', 'payments', 'string', true, false, 'Manual transfer account number'],
            'finance.provider.manual.instructions' => ['', 'payments', 'text', true, false, 'Manual transfer instructions'],

            'finance.provider.stripe.enabled' => [false, 'payments', 'boolean', false, false, 'Stripe (international) enabled'],
            'finance.provider.stripe.environment' => ['sandbox', 'payments', 'string', false, false, 'Stripe environment (sandbox|production)'],
            'finance.provider.stripe.secret_key' => ['', 'payments', 'string', false, true, 'Stripe secret key'],
            'finance.provider.stripe.webhook_secret' => ['', 'payments', 'string', false, true, 'Stripe webhook signing secret'],
            'finance.provider.stripe.currency' => ['USD', 'payments', 'string', false, false, 'Stripe currency'],
        ];

        $sort = [];
        foreach ($settings as $key => [$value, $group, $type, $isPublic, $isEncrypted, $label]) {
            $sort[$group] = ($sort[$group] ?? 0) + 10;
            $setting = Setting::query()->firstOrCreate(
                ['key' => $key],
                [
                    'value' => Setting::encodeValue($value, $isEncrypted),
                    'type' => $type, 'group' => $group, 'setting_group_id' => $groups[$group]->id,
                    'is_public' => $isPublic, 'is_encrypted' => $isEncrypted,
                    'label' => $label, 'description' => '', 'sort_order' => $sort[$group],
                ],
            );
            if ($isEncrypted && ! $setting->is_encrypted) {
                $setting->value = Setting::encodeValue($setting->decodedValue(), encrypted: true);
            }
            $setting->fill([
                'type' => $type, 'group' => $group, 'setting_group_id' => $groups[$group]->id,
                'is_public' => $isPublic, 'is_encrypted' => $isEncrypted,
                'label' => $label, 'sort_order' => $sort[$group],
            ])->save();
        }
    }

    private function seedTemplates(): void
    {
        $placeholders = ['name', 'app_name', 'amount', 'currency'];
        $templates = [
            ['wallet_recharged', 'en', 'Wallet recharged', 'Namaste {{name}}, {{currency}} {{amount}} has been added to your {{app_name}} wallet.'],
            ['wallet_recharged', 'ne', 'वालेट रिचार्ज भयो', 'नमस्ते {{name}}, तपाईंको {{app_name}} वालेटमा {{currency}} {{amount}} थपिएको छ।'],
            ['wallet_recharged', 'hi', 'वॉलेट रिचार्ज हुआ', 'नमस्ते {{name}}, आपके {{app_name}} वॉलेट में {{currency}} {{amount}} जोड़ा गया है।'],
            ['payment_failed', 'en', 'Payment failed', 'Namaste {{name}}, your {{app_name}} payment of {{currency}} {{amount}} did not complete. No amount was credited.'],
            ['payment_failed', 'ne', 'भुक्तानी असफल', 'नमस्ते {{name}}, तपाईंको {{currency}} {{amount}} को {{app_name}} भुक्तानी पूरा भएन। कुनै रकम थपिएको छैन।'],
            ['payment_failed', 'hi', 'भुगतान असफल', 'नमस्ते {{name}}, आपका {{currency}} {{amount}} का {{app_name}} भुगतान पूरा नहीं हुआ। कोई राशि नहीं जोड़ी गई।'],
            ['refund_issued', 'en', 'Refund issued', 'Namaste {{name}}, a refund of {{currency}} {{amount}} has been issued for your {{app_name}} payment.'],
            ['refund_issued', 'ne', 'फिर्ता जारी भयो', 'नमस्ते {{name}}, तपाईंको {{app_name}} भुक्तानीका लागि {{currency}} {{amount}} फिर्ता जारी गरिएको छ।'],
            ['refund_issued', 'hi', 'रिफंड जारी हुआ', 'नमस्ते {{name}}, आपके {{app_name}} भुगतान के लिए {{currency}} {{amount}} का रिफंड जारी किया गया है।'],
            ['withdrawal_paid', 'en', 'Withdrawal paid', 'Namaste {{name}}, your withdrawal of {{currency}} {{amount}} from {{app_name}} has been paid.'],
            ['withdrawal_paid', 'ne', 'झिकाइ भुक्तानी भयो', 'नमस्ते {{name}}, {{app_name}} बाट तपाईंको {{currency}} {{amount}} झिकाइ भुक्तानी भएको छ।'],
            ['withdrawal_paid', 'hi', 'निकासी का भुगतान हुआ', 'नमस्ते {{name}}, {{app_name}} से आपकी {{currency}} {{amount}} निकासी का भुगतान हो गया है।'],
            ['withdrawal_rejected', 'en', 'Withdrawal rejected', 'Namaste {{name}}, your withdrawal request of {{currency}} {{amount}} on {{app_name}} was rejected and the amount returned to your available balance.'],
            ['withdrawal_rejected', 'ne', 'झिकाइ अस्वीकृत', 'नमस्ते {{name}}, {{app_name}} मा तपाईंको {{currency}} {{amount}} झिकाइ अनुरोध अस्वीकृत भयो र रकम उपलब्ध ब्यालेन्समा फिर्ता भयो।'],
            ['withdrawal_rejected', 'hi', 'निकासी अस्वीकृत', 'नमस्ते {{name}}, {{app_name}} पर आपका {{currency}} {{amount}} निकासी अनुरोध अस्वीकृत हुआ और राशि उपलब्ध बैलेंस में लौट आई।'],
        ];
        foreach ($templates as [$key, $locale, $subject, $body]) {
            foreach (['database', 'mail'] as $channel) {
                NotificationTemplate::query()->firstOrCreate(
                    ['key' => $key, 'locale' => $locale, 'channel' => $channel],
                    ['subject' => $subject, 'body' => $body, 'placeholders' => $placeholders],
                );
            }
        }
    }
}
