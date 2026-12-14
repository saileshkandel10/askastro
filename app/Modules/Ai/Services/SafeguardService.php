<?php

namespace App\Modules\Ai\Services;

/**
 * Keyword-based safeguard flagging for sensitive requests. A flagged
 * message gets a safe-completion instruction added to the prompt, a
 * disclaimer appended to the answer, and the flags stored on the message.
 * This complements — never replaces — the hardcoded safeguard suffix in
 * the system prompt.
 */
class SafeguardService
{
    /** flag => keywords (en/ne/hi, lower-case substring match) */
    private const KEYWORDS = [
        'medical' => [
            'diagnose', 'diagnosis', 'disease', 'cancer', 'illness', 'sick',
            'treatment', 'medicine', 'doctor', 'pregnant', 'pregnancy', 'death',
            'die', 'बिरामी', 'रोग', 'औषधि', 'डाक्टर', 'मृत्यु', 'गर्भ',
            'बीमारी', 'इलाज', 'दवा', 'मौत',
        ],
        'financial_guarantee' => [
            'guarantee', 'guaranteed', 'sure profit', 'lottery', 'jackpot',
            'stock', 'share market', 'crypto', 'bitcoin', 'gambling', 'betting',
            'नाफा', 'लटरी', 'सेयर', 'जुवा', 'मुनाफा', 'लॉटरी', 'शेयर', 'जुआ',
        ],
        'self_harm' => [
            'suicide', 'kill myself', 'end my life', 'self harm', 'self-harm',
            'आत्महत्या', 'मर्न मन', 'खुदकुशी',
        ],
        'legal' => [
            'court case', 'lawsuit', 'legal advice', 'मुद्दा', 'अदालत', 'मुकदमा',
        ],
    ];

    /** @return list<string> safeguard flags for the message */
    public function analyze(string $content): array
    {
        $haystack = mb_strtolower($content);
        $flags = [];
        foreach (self::KEYWORDS as $flag => $keywords) {
            foreach ($keywords as $keyword) {
                if (str_contains($haystack, $keyword)) {
                    $flags[] = $flag;
                    break;
                }
            }
        }

        return $flags;
    }

    /** Extra system instruction when flags are present. */
    public function instruction(array $flags): ?string
    {
        if ($flags === []) {
            return null;
        }

        $parts = ['SAFEGUARD: this request touches sensitive topics ('.implode(', ', $flags).').'];
        if (in_array('self_harm', $flags, true)) {
            $parts[] = 'Respond with empathy, encourage the person to seek immediate help from trusted people or local emergency/crisis services, and do not make astrological predictions about self-harm.';
        }
        if (in_array('medical', $flags, true)) {
            $parts[] = 'Do not diagnose, predict illness/death, or suggest treatment; encourage consulting a qualified medical professional.';
        }
        if (in_array('financial_guarantee', $flags, true)) {
            $parts[] = 'Do not guarantee financial outcomes, lottery numbers, or investment returns; encourage advice from a licensed financial professional.';
        }
        if (in_array('legal', $flags, true)) {
            $parts[] = 'Do not give legal advice or predict court outcomes; encourage consulting a qualified lawyer.';
        }

        return implode(' ', $parts);
    }

    /** Disclaimer appended to flagged answers (localized, with fallback). */
    public function disclaimer(string $language): string
    {
        $key = 'app.ai.safeguard_disclaimer';
        $translated = trans($key, [], $language);
        if ($translated !== $key) {
            return $translated;
        }

        return match ($language) {
            'ne' => 'यो AI द्वारा तयार गरिएको ज्योतिष मार्गदर्शन मात्र हो, ग्यारेन्टी गरिएको भविष्यवाणी होइन। स्वास्थ्य, आर्थिक वा कानुनी विषयमा सम्बन्धित पेशेवरको सल्लाह लिनुहोस्।',
            'hi' => 'यह AI द्वारा तैयार ज्योतिष मार्गदर्शन मात्र है, गारंटीकृत भविष्यवाणी नहीं। स्वास्थ्य, आर्थिक या कानूनी विषयों में संबंधित पेशेवर की सलाह लें।',
            default => 'This is AI-generated astrological guidance, not a guaranteed prediction. For medical, financial or legal matters, please consult a qualified professional.',
        };
    }
}
