<?php

namespace App\Modules\Ai\Support;

/**
 * Topic presets. The instruction is appended to the system prompt
 * (server-side, English — it instructs the model, it is not UI copy);
 * suggested questions are frontend i18n (app.ai.suggested.{topic}.*).
 */
final class AiTopics
{
    public const TOPICS = [
        'general',
        'birth_chart',
        'career',
        'relationship',
        'marriage_compatibility',
        'education',
        'dasha',
        'daily',
        'personalized_horoscope',
    ];

    public const LANGUAGES = ['en', 'ne', 'hi'];

    public static function isValid(string $topic): bool
    {
        return in_array($topic, self::TOPICS, true);
    }

    public static function instruction(string $topic): string
    {
        return match ($topic) {
            'birth_chart' => 'Topic: birth chart (kundli) interpretation. Explain the provided lagna, graha placements, yogas and doshas in plain language.',
            'career' => 'Topic: career and profession. Focus on the 10th house, its lord, Saturn, Mercury, Sun and the current dasha from the provided chart data. Do not guarantee job outcomes or income.',
            'relationship' => 'Topic: relationships. Focus on the 7th house, Venus, Moon and relevant dasha periods from the provided chart data. Be respectful and non-judgmental.',
            'marriage_compatibility' => 'Topic: marriage compatibility between the two provided charts (Chart A and Chart B). Compare Moon signs/nakshatras, Venus, Mars (Mangal dosha), 7th houses and dashas. Never declare a match definitively good or bad; describe strengths and areas needing understanding.',
            'education' => 'Topic: education and learning. Focus on the 4th/5th/9th houses, Mercury, Jupiter and the current dasha from the provided chart data.',
            'dasha' => 'Topic: Vimshottari dasha. Explain the provided current mahadasha/antardasha, what themes they traditionally indicate, and the timing given in the chart data. Do not invent dasha dates.',
            'daily' => 'Topic: daily guidance. Use the provided current transits relative to the natal Moon and lagna. Keep it practical and brief; no guaranteed predictions for the day.',
            'personalized_horoscope' => 'Topic: personalized horoscope. Base it only on the provided natal chart, current dasha and current transits — this is AI-generated guidance, not an editorial or calculated horoscope.',
            default => 'Topic: general Vedic astrology guidance based on the provided chart data.',
        };
    }
}
