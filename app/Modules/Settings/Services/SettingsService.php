<?php

namespace App\Modules\Settings\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Settings\Models\Setting;
use App\Modules\Settings\Models\SettingGroup;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class SettingsService
{
    private const CACHE_KEY = 'askastro.settings.all';

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Raw cached rows: key => {value (envelope payload; ciphertext when
     * encrypted), type, group, setting_group_id, is_public, is_encrypted,
     * label, description, sort_order}. Plaintext secrets are never cached.
     *
     * @return array<string, array<string, mixed>>
     */
    private function rows(): array
    {
        try {
            return Cache::rememberForever(self::CACHE_KEY, function (): array {
                return Setting::query()->get()
                    ->mapWithKeys(fn (Setting $s) => [$s->key => [
                        'value' => $s->rawValue(),
                        'type' => $s->type,
                        'group' => $s->group,
                        'setting_group_id' => $s->setting_group_id,
                        'is_public' => (bool) $s->is_public,
                        'is_encrypted' => (bool) $s->is_encrypted,
                        'label' => $s->label,
                        'description' => $s->description,
                        'sort_order' => (int) $s->sort_order,
                    ]])
                    ->all();
            });
        } catch (QueryException) {
            return [];
        }
    }

    private function decodeRow(string $key, array $row): mixed
    {
        if (! ($row['is_encrypted'] ?? false)) {
            return $row['value'] ?? null;
        }

        $setting = new Setting(['key' => $key, 'is_encrypted' => true]);
        $setting->value = Setting::encodeValue($row['value'] ?? null);

        return $setting->decodedValue();
    }

    /**
     * All non-encrypted settings as key => value, cached, with config
     * defaults for keys not yet seeded. Encrypted settings are deliberately
     * excluded so bulk consumers (admin index, Inertia) can never leak a
     * secret; read those one by one via get().
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        $defaults = (array) config('askastro.settings_defaults', []);
        $stored = [];

        foreach ($this->rows() as $key => $row) {
            if (! ($row['is_encrypted'] ?? false)) {
                $stored[$key] = $row['value'] ?? null;
            }
        }

        return array_merge($defaults, $stored);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $rows = $this->rows();

        if (array_key_exists($key, $rows)) {
            return $this->decodeRow($key, $rows[$key]);
        }

        $defaults = (array) config('askastro.settings_defaults', []);

        return array_key_exists($key, $defaults) ? $defaults[$key] : $default;
    }

    public function isEncrypted(string $key): bool
    {
        return (bool) ($this->rows()[$key]['is_encrypted'] ?? false);
    }

    /**
     * Settings grouped by their group key (setting_groups.key / legacy
     * settings.group), each group ordered by sort_order. Encrypted values
     * are masked as null with 'is_encrypted' => true unless explicitly
     * requested server-side.
     *
     * @return array<string, list<array{key: string, value: mixed, type: string, label: ?string, description: ?string, is_public: bool, is_encrypted: bool, sort_order: int}>>
     */
    public function grouped(bool $includeEncryptedValues = false): array
    {
        $groups = [];

        foreach ($this->rows() as $key => $row) {
            $encrypted = (bool) ($row['is_encrypted'] ?? false);
            $groups[$row['group'] ?? 'platform'][] = [
                'key' => $key,
                'value' => $encrypted && ! $includeEncryptedValues
                    ? null
                    : $this->decodeRow($key, $row),
                'type' => $row['type'] ?? 'string',
                'label' => $row['label'] ?? null,
                'description' => $row['description'] ?? null,
                'is_public' => (bool) ($row['is_public'] ?? false),
                'is_encrypted' => $encrypted,
                'sort_order' => (int) ($row['sort_order'] ?? 0),
            ];
        }

        foreach ($groups as &$items) {
            usort($items, fn ($a, $b) => [$a['sort_order'], $a['key']] <=> [$b['sort_order'], $b['key']]);
        }

        return $groups;
    }

    /**
     * Create or update a setting, bust the cache and write an audit entry.
     * Encrypted settings (existing flag, or $isEncrypted: true) store a
     * Crypt-encrypted payload and are audit-logged redacted.
     */
    public function set(
        string $key,
        mixed $value,
        ?User $actor = null,
        ?Request $request = null,
        ?string $group = null,
        ?bool $isPublic = null,
        ?bool $isEncrypted = null,
        ?string $type = null,
        ?string $label = null,
        ?string $description = null,
        ?int $settingGroupId = null,
        ?int $sortOrder = null,
    ): Setting {
        $setting = Setting::query()->firstOrNew(['key' => $key]);
        $encrypted = $isEncrypted ?? (bool) $setting->is_encrypted;
        $old = $setting->exists ? $this->get($key) : $this->get($key);

        $setting->value = Setting::encodeValue($value, $encrypted);
        $setting->is_encrypted = $encrypted;
        $setting->type = $type ?? ($setting->exists && $setting->type ? $setting->type : $this->typeOf($value));
        $setting->group = $group ?? $setting->group ?? explode('.', $key)[0];
        if ($isPublic !== null) {
            $setting->is_public = $isPublic;
        }
        if ($label !== null) {
            $setting->label = $label;
        }
        if ($description !== null) {
            $setting->description = $description;
        }
        if ($settingGroupId !== null) {
            $setting->setting_group_id = $settingGroupId;
        }
        if ($sortOrder !== null) {
            $setting->sort_order = $sortOrder;
        }
        $setting->save();

        $this->forgetCache();

        $this->audit->log(
            action: 'settings.updated',
            subject: $setting,
            changes: $encrypted
                ? ['key' => $key, 'old' => '[redacted]', 'new' => '[redacted]']
                : ['key' => $key, 'old' => $old, 'new' => $value],
            actor: $actor,
            request: $request,
        );

        return $setting;
    }

    /**
     * Settings safe to expose to guests / the frontend: is_public rows only,
     * never encrypted ones. Before seeding, the platform defaults that were
     * public in Phase 1 are still shared.
     *
     * @return array<string, mixed>
     */
    public function publicSettings(): array
    {
        $rows = $this->rows();

        if ($rows === []) {
            $publicKeys = ['platform.name', 'platform.default_locale', 'platform.default_currency', 'platform.timezone'];

            return array_intersect_key($this->all(), array_flip($publicKeys));
        }

        $public = [];
        foreach ($rows as $key => $row) {
            if (($row['is_public'] ?? false) && ! ($row['is_encrypted'] ?? false)) {
                $public[$key] = $row['value'] ?? null;
            }
        }

        return $public;
    }

    /**
     * Setting group metadata ordered for the configuration center UI.
     *
     * @return list<array{key: string, name: string, description: ?string, sort_order: int}>
     */
    public function groupMeta(): array
    {
        try {
            return SettingGroup::query()
                ->orderBy('sort_order')->orderBy('key')->get()
                ->map(fn ($g) => [
                    'key' => $g->key,
                    'name' => $g->name,
                    'description' => $g->description,
                    'sort_order' => (int) $g->sort_order,
                ])->all();
        } catch (QueryException) {
            return [];
        }
    }

    public function exists(string $key): bool
    {
        return array_key_exists($key, $this->rows());
    }

    /** @return array<string, string> key => type for every stored setting */
    public function types(): array
    {
        return array_map(fn (array $row) => $row['type'] ?? 'string', $this->rows());
    }

    /**
     * Apply a validated grouped update. Encrypted fields are write-only:
     * a blank/null value keeps the existing secret. Image/file values may
     * be UploadedFile instances (stored on the public disk under
     * settings/{group}/, old file deleted, setting value = path) or an
     * empty string to clear. Every change is audit-logged via set()
     * (encrypted values redacted) and the cache is invalidated.
     *
     * @param  array<string, mixed>  $values
     * @return list<string> keys actually changed
     */
    public function updateMany(array $values, ?User $actor = null, ?Request $request = null): array
    {
        $changed = [];

        foreach ($values as $key => $value) {
            if ($this->isEncrypted($key) && ($value === null || $value === '')) {
                continue; // blank = keep existing secret
            }

            if ($value instanceof UploadedFile) {
                $group = explode('.', $key)[0];
                $path = $value->store("settings/{$group}", 'public');
                // Final-audit fix: SVG logos are stored on the public disk;
                // strip script/event-handler content so a crafted SVG
                // cannot execute same-origin when navigated to directly.
                if (str_ends_with(strtolower($path), '.svg')) {
                    $svg = (string) Storage::disk('public')->get($path);
                    $svg = preg_replace('#<script\b[^>]*>.*?</script\s*>#is', '', $svg);
                    $svg = preg_replace('#\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $svg);
                    $svg = preg_replace('#(href|xlink:href)\s*=\s*("javascript:[^"]*"|\'javascript:[^\']*\')#i', '$1="#"', $svg);
                    Storage::disk('public')->put($path, $svg);
                }
                $old = $this->get($key);
                $this->set($key, $path, actor: $actor, request: $request);
                if (is_string($old) && $old !== '' && $old !== $path) {
                    Storage::disk('public')->delete($old);
                }
                $changed[] = $key;

                continue;
            }

            $type = $this->types()[$key] ?? null;
            if (in_array($type, ['image', 'file'], true) && ($value === '' || $value === null)) {
                $old = $this->get($key);
                if (is_string($old) && $old !== '') {
                    Storage::disk('public')->delete($old);
                }
                $value = '';
            }

            $this->set($key, $value, actor: $actor, request: $request);
            $changed[] = $key;
        }

        return $changed;
    }

    /**
     * Structured public settings for the frontend (Inertia shared prop
     * platformSettings). Only non-empty contact/social links are included
     * so the UI renders configured links only.
     *
     * @return array<string, mixed>
     */
    public function structuredPublicSettings(): array
    {
        $logo = (string) $this->get('general.logo', '');
        $favicon = (string) $this->get('general.favicon', '');

        $social = [];
        foreach (['facebook', 'instagram', 'youtube', 'tiktok', 'x', 'linkedin'] as $network) {
            $url = trim((string) $this->get("social.{$network}_url", ''));
            if ($url !== '') {
                $social[$network] = $url;
            }
        }

        return [
            'name' => (string) $this->get('platform.name', 'ASK ASTRO'),
            'tagline' => (string) $this->get('general.tagline', ''),
            'logo_url' => $logo !== '' ? Storage::disk('public')->url($logo) : null,
            'favicon_url' => $favicon !== '' ? Storage::disk('public')->url($favicon) : null,
            'default_locale' => (string) $this->get('platform.default_locale', 'en'),
            'default_currency' => (string) $this->get('platform.default_currency', 'NPR'),
            'timezone' => (string) $this->get('platform.timezone', 'Asia/Kathmandu'),
            'date_format' => (string) $this->get('localization.date_format', 'Y-m-d'),
            'time_format' => (string) $this->get('localization.time_format', 'H:i'),
            'contact' => array_filter([
                'email' => trim((string) $this->get('contact.email', '')) ?: null,
                'phone' => trim((string) $this->get('contact.phone', '')) ?: null,
                'address' => trim((string) $this->get('contact.address', '')) ?: null,
            ]),
            'social' => $social,
            'registration_enabled' => (bool) $this->get('registration.enabled', true),
            'maintenance' => [
                'enabled' => (bool) $this->get('maintenance.enabled', false),
                'message' => (string) $this->get('maintenance.message', ''),
            ],
            'pwa' => [
                'name' => (string) $this->get('pwa.name', 'ASK ASTRO'),
                'short_name' => (string) $this->get('pwa.short_name', 'ASK ASTRO'),
                'theme_color' => (string) $this->get('pwa.theme_color', '#11152C'),
                'background_color' => (string) $this->get('pwa.background_color', '#F6F1E8'),
            ],
        ];
    }

    public function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    private function typeOf(mixed $value): string
    {
        return match (true) {
            is_bool($value) => 'boolean',
            is_int($value) => 'integer',
            is_float($value) => 'decimal',
            is_array($value) => 'json',
            default => 'string',
        };
    }
}
