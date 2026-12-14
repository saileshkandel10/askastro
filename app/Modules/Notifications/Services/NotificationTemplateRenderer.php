<?php

namespace App\Modules\Notifications\Services;

use App\Modules\Notifications\Models\NotificationTemplate;
use Illuminate\Database\QueryException;

/**
 * Renders DB notification_templates with locale fallback
 * (requested locale -> en). Returns null when no template exists so callers
 * can fall back to localized lang strings; never fabricates content.
 */
class NotificationTemplateRenderer
{
    /**
     * @param  array<string, scalar|null>  $placeholders
     * @return array{subject: ?string, body: ?string, locale: string, channel: string, key: string}|null
     */
    public function render(string $key, string $channel, ?string $locale = null, array $placeholders = []): ?array
    {
        $locale ??= app()->getLocale();
        $locales = array_values(array_unique([$locale, 'en']));

        try {
            $template = NotificationTemplate::query()
                ->where('key', $key)
                ->where('channel', $channel)
                ->whereIn('locale', $locales)
                ->get()
                ->sortBy(fn (NotificationTemplate $t) => array_search($t->locale, $locales, true))
                ->first();
        } catch (QueryException) {
            return null;
        }

        if ($template === null) {
            return null;
        }

        $rendered = $template->render($placeholders);

        return [
            'subject' => $rendered['subject'],
            'body' => $rendered['body'],
            'locale' => $template->locale,
            'channel' => $channel,
            'key' => $key,
        ];
    }

    /**
     * Render, or fall back to the given subject/body (typically lang lines).
     *
     * @param  array<string, scalar|null>  $placeholders
     * @return array{subject: ?string, body: ?string, locale: string, channel: string, key: string}
     */
    public function renderOrFallback(
        string $key,
        string $channel,
        ?string $locale,
        array $placeholders,
        ?string $fallbackSubject,
        ?string $fallbackBody,
    ): array {
        return $this->render($key, $channel, $locale, $placeholders) ?? [
            'subject' => $fallbackSubject,
            'body' => $fallbackBody,
            'locale' => $locale ?? app()->getLocale(),
            'channel' => $channel,
            'key' => $key,
        ];
    }
}
