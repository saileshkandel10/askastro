<?php
namespace App\Modules\Notifications\Services;

use App\Models\User;
use App\Modules\Notifications\Models\NotificationDelivery;
use App\Modules\Notifications\Models\NotificationPreference;
use App\Modules\Notifications\Models\PushSubscription;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Multi-channel notification delivery with honest status logging.
 * Channels: in_app (database), email (Laravel mail), sms (generic HTTP
 * provider adapter), push (web-push VAPID architecture).
 * Unconfigured provider => delivery row status skipped_unconfigured,
 * NEVER reported as sent. User preferences per channel/category are
 * honoured (transactional category 'account' cannot be disabled for
 * in_app/email). Templates are admin-editable NotificationTemplate rows
 * (en/ne/hi) with lang fallback.
 */
class NotificationDeliveryService
{
    public const CHANNELS = ['in_app', 'email', 'sms', 'push'];
    public const CATEGORIES = ['account', 'consultation', 'puja', 'shop', 'courses', 'membership', 'support', 'marketing', 'general'];

    public function __construct(
        private readonly SettingsService $settings,
        private readonly NotificationTemplateRenderer $templates,
    ) {}

    public function channelConfigured(string $channel): bool
    {
        return match ($channel) {
            'in_app' => true,
            'email' => (bool) $this->settings->get('notifications.email_enabled', false),
            'sms' => (bool) $this->settings->get('notifications.sms_enabled', false)
                && trim((string) $this->settings->get('notifications.sms_endpoint', '')) !== '',
            'push' => (bool) $this->settings->get('notifications.push_enabled', false)
                && trim((string) $this->settings->get('notifications.push_vapid_public_key', '')) !== ''
                && trim((string) $this->settings->get('notifications.push_vapid_private_key', '')) !== ''
                && trim((string) $this->settings->get('notifications.push_vapid_subject', '')) !== '',
            default => false,
        };
    }

    public function preferenceEnabled(User $user, string $channel, string $category): bool
    {
        if ($category === 'account' && in_array($channel, ['in_app', 'email'], true)) return true;
        if (! Schema::hasTable('notification_preferences')) return true;
        $pref = NotificationPreference::query()->where('user_id', $user->id)
            ->where('channel', $channel)->where('category', $category)->first();
        if ($pref) return (bool) $pref->enabled;
        // Marketing requires explicit opt-in consent.
        if ($category === 'marketing') return false;
        return true;
    }

    public function setPreference(User $user, string $channel, string $category, bool $enabled): NotificationPreference
    {
        return NotificationPreference::query()->updateOrCreate(
            ['user_id' => $user->id, 'channel' => $channel, 'category' => $category],
            ['enabled' => $enabled, 'consent_at' => $enabled ? now() : null],
        );
    }

    public function preferencesFor(User $user): array
    {
        $rows = Schema::hasTable('notification_preferences')
            ? NotificationPreference::query()->where('user_id', $user->id)->get()->keyBy(fn ($p) => $p->channel.':'.$p->category)
            : collect();
        $out = [];
        foreach (self::CHANNELS as $channel) {
            foreach (self::CATEGORIES as $category) {
                $out[] = [
                    'channel' => $channel, 'category' => $category,
                    'enabled' => $this->preferenceEnabled($user, $channel, $category),
                    'configured' => $this->channelConfigured($channel),
                    'consent_at' => $rows->get($channel.':'.$category)?->consent_at?->toIso8601String(),
                ];
            }
        }
        return $out;
    }

    /**
     * Send on all enabled channels (or given subset). Returns deliveries.
     * @return list<NotificationDelivery>
     */
    public function send(User $user, string $templateKey, string $category = 'general', array $placeholders = [], ?string $url = null, ?array $channels = null): array
    {
        $channels ??= self::CHANNELS;
        $deliveries = [];
        foreach ($channels as $channel) {
            $deliveries[] = $this->sendChannel($user, $channel, $templateKey, $category, $placeholders, $url);
        }
        return $deliveries;
    }

    public function sendChannel(User $user, string $channel, string $templateKey, string $category, array $placeholders = [], ?string $url = null): NotificationDelivery
    {
        $locale = $user->locale ?: app()->getLocale();
        $templateChannel = $channel === 'in_app' ? 'database' : ($channel === 'email' ? 'mail' : $channel);
        $rendered = $this->templates->renderOrFallback($templateKey, $templateChannel, $locale, $placeholders,
            __('app.phase10.notifications.'.$templateKey.'.subject', $placeholders),
            __('app.phase10.notifications.'.$templateKey.'.body', $placeholders));
        $subject = $rendered['subject'];
        $body = $rendered['body'];
        if (str_starts_with((string) $subject, 'app.phase10')) $subject = $templateKey;
        if (str_starts_with((string) $body, 'app.phase10')) $body = $subject;

        $delivery = NotificationDelivery::create([
            'user_id' => $user->id, 'channel' => $channel, 'category' => $category,
            'template_key' => $templateKey, 'locale' => $rendered['locale'] ?? $locale,
            'subject' => $subject, 'body' => $body, 'status' => 'queued',
            'recipient' => $this->maskedRecipient($user, $channel),
            'metadata' => ['url' => $url, 'placeholders' => $placeholders],
        ]);
        return $this->attempt($delivery, $user, $url);
    }

    public function retry(NotificationDelivery $delivery): NotificationDelivery
    {
        $user = User::query()->find($delivery->user_id);
        if (! $user) return $delivery;
        return $this->attempt($delivery, $user, $delivery->metadata['url'] ?? null);
    }

    private function attempt(NotificationDelivery $delivery, User $user, ?string $url): NotificationDelivery
    {
        $channel = $delivery->channel;
        if (! $this->preferenceEnabled($user, $channel, $delivery->category)) {
            $delivery->update(['status' => 'skipped_preference']);
            return $delivery;
        }
        if (! $this->channelConfigured($channel)) {
            $delivery->update(['status' => 'skipped_unconfigured', 'error' => 'Provider not configured for channel '.$channel]);
            return $delivery;
        }
        $delivery->increment('attempts');
        try {
            match ($channel) {
                'in_app' => $this->deliverInApp($user, $delivery, $url),
                'email' => $this->deliverEmail($user, $delivery, $url),
                'sms' => $this->deliverSms($user, $delivery),
                'push' => $this->deliverPush($user, $delivery, $url),
                default => throw new \InvalidArgumentException('Unknown channel'),
            };
            $delivery->update(['status' => 'sent', 'sent_at' => now(), 'error' => null]);
        } catch (\Throwable $e) {
            $delivery->update(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 500)]);
        }
        return $delivery->fresh();
    }

    private function deliverInApp(User $user, NotificationDelivery $d, ?string $url): void
    {
        $user->notify(new class($d, $url) extends \Illuminate\Notifications\Notification {
            public function __construct(private $d, private $url) {}
            public function via($n): array { return ['database']; }
            public function toArray($n): array
            {
                return ['key' => $this->d->template_key, 'subject' => $this->d->subject, 'body' => $this->d->body,
                    'url' => $this->url, 'category' => $this->d->category];
            }
        });
    }

    private function deliverEmail(User $user, NotificationDelivery $d, ?string $url): void
    {
        if (! $user->email) throw new \RuntimeException('User has no email address.');
        Mail::raw(trim($d->body.($url ? "\n\n".url($url) : '')), function ($m) use ($user, $d) {
            $m->to($user->email)->subject($d->subject ?: 'ASK ASTRO');
        });
    }

    /** Generic HTTP SMS adapter: POST JSON {to,message,sender} with bearer key from encrypted settings. */
    private function deliverSms(User $user, NotificationDelivery $d): void
    {
        if (! $user->phone) throw new \RuntimeException('User has no phone number.');
        $endpoint = (string) $this->settings->get('notifications.sms_endpoint', '');
        $apiKey = (string) $this->settings->get('notifications.sms_api_key', '');
        $response = Http::timeout(15)->connectTimeout(5)->withToken($apiKey)->post($endpoint, [
            'to' => $user->phone, 'message' => $d->body,
            'sender' => (string) $this->settings->get('notifications.sms_sender', 'ASKASTRO'),
        ]);
        if (! $response->successful()) throw new \RuntimeException('SMS provider HTTP '.$response->status());
    }

    /**
     * Web push (Phase 11): native RFC 8291/8292 sender. Sends to every
     * subscription of the user; gone subscriptions (404/410) are
     * pruned. Success requires at least one 2xx from a push service —
     * anything else is logged failed, never claimed sent.
     */
    private function deliverPush(User $user, NotificationDelivery $d, ?string $url): void
    {
        $subs = PushSubscription::query()->where('user_id', $user->id)->get();
        if ($subs->isEmpty()) throw new \RuntimeException('No push subscription for user.');
        $sender = app(WebPushSender::class);
        $public = (string) $this->settings->get('notifications.push_vapid_public_key', '');
        $private = (string) $this->settings->get('notifications.push_vapid_private_key', '');
        $subject = (string) $this->settings->get('notifications.push_vapid_subject', '');
        $payload = ['title' => $d->subject ?: 'ASK ASTRO', 'body' => (string) $d->body,
            'url' => $url && str_starts_with($url, '/') ? $url : '/notifications'];
        $sent = 0;
        $errors = [];
        foreach ($subs as $sub) {
            try {
                $status = $sender->send($sub->endpoint, (array) $sub->keys, $payload, $public, $private, $subject);
                if ($status >= 200 && $status < 300) {
                    $sent++;
                } elseif (in_array($status, [404, 410], true)) {
                    $sub->delete();
                    $errors[] = 'subscription gone (HTTP '.$status.'), pruned';
                } else {
                    $errors[] = 'push service HTTP '.$status;
                }
            } catch (\Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }
        if ($sent === 0) {
            throw new \RuntimeException('Web push failed: '.implode('; ', array_slice($errors, 0, 3)));
        }
    }

    private function maskedRecipient(User $user, string $channel): ?string
    {
        return match ($channel) {
            'email' => $user->email ? Str::mask($user->email, '*', 2, max(0, strpos($user->email, '@') - 2)) : null,
            'sms' => $user->phone ? Str::mask($user->phone, '*', 3, max(0, strlen($user->phone) - 6)) : null,
            default => 'user:'.$user->id,
        };
    }

    public function subscribePush(User $user, string $endpoint, ?array $keys, ?string $userAgent = null): PushSubscription
    {
        // Final-audit fixes: reject SSRF endpoints at subscribe time, and
        // never reassign another user's endpoint to the caller.
        WebPushSender::assertPublicHost((string) parse_url($endpoint, PHP_URL_HOST));
        $existing = PushSubscription::query()->where('endpoint_hash', hash('sha256', $endpoint))->first();
        if ($existing && $existing->user_id !== $user->id) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'endpoint' => [__('app.phase11.security.attachment_type_not_allowed')],
            ]);
        }

        return PushSubscription::query()->updateOrCreate(
            ['endpoint_hash' => hash('sha256', $endpoint)],
            ['user_id' => $user->id, 'endpoint' => $endpoint, 'keys' => $keys, 'user_agent' => $userAgent],
        );
    }

    /** Remove only the caller's own subscription (by endpoint). */
    public function unsubscribePush(User $user, string $endpoint): int
    {
        return PushSubscription::query()
            ->where('user_id', $user->id)
            ->where('endpoint_hash', hash('sha256', $endpoint))
            ->delete();
    }

    public static function presentDelivery(NotificationDelivery $d): array
    {
        return [
            'id' => $d->id, 'user_id' => $d->user_id, 'channel' => $d->channel, 'category' => $d->category,
            'template_key' => $d->template_key, 'recipient' => $d->recipient, 'locale' => $d->locale,
            'subject' => $d->subject, 'status' => $d->status, 'attempts' => $d->attempts,
            'error' => $d->error, 'sent_at' => $d->sent_at?->toIso8601String(),
            'created_at' => $d->created_at?->toIso8601String(),
        ];
    }
}
