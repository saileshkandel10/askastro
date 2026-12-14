<?php

namespace Database\Seeders;

use App\Modules\Notifications\Models\NotificationTemplate;
use Illuminate\Database\Seeder;

/**
 * Transactional templates in en/ne/hi using {{placeholder}} syntax
 * (NotificationTemplate::render). firstOrCreate only, so admin edits in
 * the database survive re-seeding.
 *
 * Channels: welcome mail+database, email_verification mail,
 * password_reset mail, otp_code sms+mail.
 */
class NotificationTemplateSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->templates() as [$key, $locale, $channel, $subject, $body, $placeholders]) {
            NotificationTemplate::query()->firstOrCreate(
                ['key' => $key, 'locale' => $locale, 'channel' => $channel],
                ['subject' => $subject, 'body' => $body, 'placeholders' => $placeholders],
            );
        }
    }

    /** @return list<array{string, string, string, ?string, string, list<string>}> */
    private function templates(): array
    {
        $welcome = ['name', 'app_name'];
        $verify = ['name', 'app_name', 'verification_url'];
        $reset = ['name', 'app_name', 'reset_url', 'expiry_minutes'];
        $otp = ['app_name', 'code', 'expiry_minutes'];

        return [
            // Welcome
            ['welcome', 'en', 'mail', 'Welcome to {{app_name}}', "Namaste {{name}},\n\nWelcome to {{app_name}}. Your account is ready — you can now explore astrologers and book a consultation.\n\n— {{app_name}}", $welcome],
            ['welcome', 'en', 'database', 'Welcome to {{app_name}}', 'Namaste {{name}}, welcome to {{app_name}}. Your account is ready.', $welcome],
            ['welcome', 'ne', 'mail', '{{app_name}} मा स्वागत छ', "नमस्ते {{name}},\n\n{{app_name}} मा स्वागत छ। तपाईंको खाता तयार छ — अब तपाईं ज्योतिषीहरू हेर्न र परामर्श बुक गर्न सक्नुहुन्छ।\n\n— {{app_name}}", $welcome],
            ['welcome', 'ne', 'database', '{{app_name}} मा स्वागत छ', 'नमस्ते {{name}}, {{app_name}} मा स्वागत छ। तपाईंको खाता तयार छ।', $welcome],
            ['welcome', 'hi', 'mail', '{{app_name}} में आपका स्वागत है', "नमस्ते {{name}},\n\n{{app_name}} में आपका स्वागत है। आपका खाता तैयार है — अब आप ज्योतिषियों को देख सकते हैं और परामर्श बुक कर सकते हैं।\n\n— {{app_name}}", $welcome],
            ['welcome', 'hi', 'database', '{{app_name}} में आपका स्वागत है', 'नमस्ते {{name}}, {{app_name}} में आपका स्वागत है। आपका खाता तैयार है।', $welcome],

            // Email verification
            ['email_verification', 'en', 'mail', 'Verify your {{app_name}} email', "Namaste {{name}},\n\nPlease verify your email address for {{app_name}} by opening this link:\n{{verification_url}}\n\nIf you did not create this account, ignore this message.", $verify],
            ['email_verification', 'ne', 'mail', 'तपाईंको {{app_name}} इमेल प्रमाणित गर्नुहोस्', "नमस्ते {{name}},\n\nकृपया यो लिङ्क खोलेर {{app_name}} का लागि तपाईंको इमेल ठेगाना प्रमाणित गर्नुहोस्:\n{{verification_url}}\n\nतपाईंले यो खाता बनाउनुभएको होइन भने यो सन्देश बेवास्ता गर्नुहोस्।", $verify],
            ['email_verification', 'hi', 'mail', 'अपना {{app_name}} ईमेल सत्यापित करें', "नमस्ते {{name}},\n\nकृपया यह लिंक खोलकर {{app_name}} के लिए अपना ईमेल पता सत्यापित करें:\n{{verification_url}}\n\nयदि आपने यह खाता नहीं बनाया है, तो इस संदेश को अनदेखा करें।", $verify],

            // Password reset
            ['password_reset', 'en', 'mail', 'Reset your {{app_name}} password', "Namaste {{name}},\n\nWe received a request to reset your {{app_name}} password. Open this link within {{expiry_minutes}} minutes:\n{{reset_url}}\n\nIf you did not request this, ignore this message.", $reset],
            ['password_reset', 'ne', 'mail', 'तपाईंको {{app_name}} पासवर्ड रिसेट गर्नुहोस्', "नमस्ते {{name}},\n\nतपाईंको {{app_name}} पासवर्ड रिसेट गर्ने अनुरोध प्राप्त भयो। {{expiry_minutes}} मिनेटभित्र यो लिङ्क खोल्नुहोस्:\n{{reset_url}}\n\nतपाईंले अनुरोध गर्नुभएको होइन भने यो सन्देश बेवास्ता गर्नुहोस्।", $reset],
            ['password_reset', 'hi', 'mail', 'अपना {{app_name}} पासवर्ड रीसेट करें', "नमस्ते {{name}},\n\nहमें आपका {{app_name}} पासवर्ड रीसेट करने का अनुरोध मिला। {{expiry_minutes}} मिनट के भीतर यह लिंक खोलें:\n{{reset_url}}\n\nयदि आपने यह अनुरोध नहीं किया है, तो इस संदेश को अनदेखा करें।", $reset],

            // OTP code
            ['otp_code', 'en', 'sms', null, 'Your {{app_name}} code is {{code}}. It expires in {{expiry_minutes}} minutes. Do not share it.', $otp],
            ['otp_code', 'en', 'mail', 'Your {{app_name}} verification code', "Your {{app_name}} verification code is {{code}}.\nIt expires in {{expiry_minutes}} minutes. Do not share it with anyone.", $otp],
            ['otp_code', 'ne', 'sms', null, 'तपाईंको {{app_name}} कोड {{code}} हो। यो {{expiry_minutes}} मिनेटमा समाप्त हुन्छ। कसैसँग साझा नगर्नुहोस्।', $otp],
            ['otp_code', 'ne', 'mail', 'तपाईंको {{app_name}} प्रमाणीकरण कोड', "तपाईंको {{app_name}} प्रमाणीकरण कोड {{code}} हो।\nयो {{expiry_minutes}} मिनेटमा समाप्त हुन्छ। कसैसँग साझा नगर्नुहोस्।", $otp],
            ['otp_code', 'hi', 'sms', null, 'आपका {{app_name}} कोड {{code}} है। यह {{expiry_minutes}} मिनट में समाप्त हो जाएगा। इसे किसी के साथ साझा न करें।', $otp],
            ['otp_code', 'hi', 'mail', 'आपका {{app_name}} सत्यापन कोड', "आपका {{app_name}} सत्यापन कोड {{code}} है।\nयह {{expiry_minutes}} मिनट में समाप्त हो जाएगा। इसे किसी के साथ साझा न करें।", $otp],
            // Astrologer application lifecycle (Phase 2)
            ['astrologer_application_submitted', 'en', 'database', 'Application submitted', 'Namaste {{name}}, your astrologer application on {{app_name}} has been submitted and is awaiting review.', $welcome],
            ['astrologer_application_submitted', 'ne', 'database', 'आवेदन पेश भयो', 'नमस्ते {{name}}, {{app_name}} मा तपाईंको ज्योतिषी आवेदन पेश भएको छ र समीक्षाको पर्खाइमा छ।', $welcome],
            ['astrologer_application_submitted', 'hi', 'database', 'आवेदन जमा हुआ', 'नमस्ते {{name}}, {{app_name}} पर आपका ज्योतिषी आवेदन जमा हो गया है और समीक्षा की प्रतीक्षा में है।', $welcome],
            ['astrologer_application_approved', 'en', 'database', 'Application approved', 'Congratulations {{name}}! Your astrologer application on {{app_name}} is approved. Your profile is now live in the marketplace.', $welcome],
            ['astrologer_application_approved', 'en', 'mail', 'Your {{app_name}} astrologer application is approved', "Congratulations {{name}}!\n\nYour astrologer application on {{app_name}} is approved and your profile is now live in the marketplace. Sign in to set your availability and go online.\n\n— {{app_name}}", $welcome],
            ['astrologer_application_approved', 'ne', 'database', 'आवेदन स्वीकृत भयो', 'बधाई छ {{name}}! {{app_name}} मा तपाईंको ज्योतिषी आवेदन स्वीकृत भएको छ। तपाईंको प्रोफाइल अब बजारमा देखिन्छ।', $welcome],
            ['astrologer_application_approved', 'ne', 'mail', 'तपाईंको {{app_name}} ज्योतिषी आवेदन स्वीकृत भयो', "बधाई छ {{name}}!\n\n{{app_name}} मा तपाईंको ज्योतिषी आवेदन स्वीकृत भएको छ र तपाईंको प्रोफाइल अब बजारमा देखिन्छ। उपलब्धता मिलाउन र अनलाइन हुन साइन इन गर्नुहोस्।\n\n— {{app_name}}", $welcome],
            ['astrologer_application_approved', 'hi', 'database', 'आवेदन स्वीकृत हुआ', 'बधाई हो {{name}}! {{app_name}} पर आपका ज्योतिषी आवेदन स्वीकृत हो गया है। आपकी प्रोफ़ाइल अब मार्केटप्लेस में लाइव है।', $welcome],
            ['astrologer_application_approved', 'hi', 'mail', 'आपका {{app_name}} ज्योतिषी आवेदन स्वीकृत हुआ', "बधाई हो {{name}}!\n\n{{app_name}} पर आपका ज्योतिषी आवेदन स्वीकृत हो गया है और आपकी प्रोफ़ाइल अब मार्केटप्लेस में लाइव है। उपलब्धता सेट करने और ऑनलाइन होने के लिए साइन इन करें।\n\n— {{app_name}}", $welcome],
            ['astrologer_application_rejected', 'en', 'database', 'Application decision', 'Namaste {{name}}, your astrologer application on {{app_name}} was not approved. Reason: {{reason}}', ['name', 'app_name', 'reason']],
            ['astrologer_application_rejected', 'ne', 'database', 'आवेदन निर्णय', 'नमस्ते {{name}}, {{app_name}} मा तपाईंको ज्योतिषी आवेदन स्वीकृत भएन। कारण: {{reason}}', ['name', 'app_name', 'reason']],
            ['astrologer_application_rejected', 'hi', 'database', 'आवेदन निर्णय', 'नमस्ते {{name}}, {{app_name}} पर आपका ज्योतिषी आवेदन स्वीकृत नहीं हुआ। कारण: {{reason}}', ['name', 'app_name', 'reason']],
            ['astrologer_corrections_requested', 'en', 'database', 'Corrections requested', 'Namaste {{name}}, please update your astrologer application on {{app_name}}: {{reason}}', ['name', 'app_name', 'reason']],
            ['astrologer_corrections_requested', 'ne', 'database', 'सुधार आवश्यक छ', 'नमस्ते {{name}}, कृपया {{app_name}} मा आफ्नो ज्योतिषी आवेदन अद्यावधिक गर्नुहोस्: {{reason}}', ['name', 'app_name', 'reason']],
            ['astrologer_corrections_requested', 'hi', 'database', 'सुधार आवश्यक है', 'नमस्ते {{name}}, कृपया {{app_name}} पर अपना ज्योतिषी आवेदन अपडेट करें: {{reason}}', ['name', 'app_name', 'reason']],
            ['astrologer_suspended', 'en', 'database', 'Profile suspended', 'Namaste {{name}}, your astrologer profile on {{app_name}} has been suspended. Reason: {{reason}}', ['name', 'app_name', 'reason']],
            ['astrologer_suspended', 'ne', 'database', 'प्रोफाइल निलम्बित', 'नमस्ते {{name}}, {{app_name}} मा तपाईंको ज्योतिषी प्रोफाइल निलम्बित गरिएको छ। कारण: {{reason}}', ['name', 'app_name', 'reason']],
            ['astrologer_suspended', 'hi', 'database', 'प्रोफ़ाइल निलंबित', 'नमस्ते {{name}}, {{app_name}} पर आपकी ज्योतिषी प्रोफ़ाइल निलंबित कर दी गई है। कारण: {{reason}}', ['name', 'app_name', 'reason']],
            ['astrologer_reactivated', 'en', 'database', 'Profile reactivated', 'Namaste {{name}}, your astrologer profile on {{app_name}} is active again.', $welcome],
            ['astrologer_reactivated', 'ne', 'database', 'प्रोफाइल पुनः सक्रिय', 'नमस्ते {{name}}, {{app_name}} मा तपाईंको ज्योतिषी प्रोफाइल फेरि सक्रिय भएको छ।', $welcome],
            ['astrologer_reactivated', 'hi', 'database', 'प्रोफ़ाइल पुनः सक्रिय', 'नमस्ते {{name}}, {{app_name}} पर आपकी ज्योतिषी प्रोफ़ाइल फिर से सक्रिय है।', $welcome],

        ];
    }
}
