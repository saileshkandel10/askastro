<?php

namespace App\Modules\Localization\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Localization\Models\Translation;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;

/**
 * DB-backed translation overrides on top of lang/{locale}/{group}.php files.
 * Lookup order for get(): DB(locale) -> lang file(locale) -> DB(en) ->
 * lang file(en) -> key. allForGroup() merges DB overrides (dot keys) over
 * the lang-file array, which is how shared Inertia translations pick up
 * admin edits. Writes are audit-logged and bust the cache.
 */
class TranslationService
{
    private const CACHE_KEY = 'askastro.translations.all';

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array<string, array<string, array<string, string>>> locale => group => key => value */
    private function rows(): array
    {
        try {
            return Cache::rememberForever(self::CACHE_KEY, function (): array {
                $rows = [];
                foreach (Translation::query()->get() as $translation) {
                    $rows[$translation->locale][$translation->group][$translation->key] = $translation->value;
                }

                return $rows;
            });
        } catch (QueryException) {
            return [];
        }
    }

    public function get(string $locale, string $group, string $key, ?string $default = null): string
    {
        $rows = $this->rows();

        if (isset($rows[$locale][$group][$key])) {
            return $rows[$locale][$group][$key];
        }

        $file = trans("{$group}.{$key}", [], $locale);
        if (is_string($file) && $file !== "{$group}.{$key}") {
            return $file;
        }

        if ($locale !== 'en') {
            if (isset($rows['en'][$group][$key])) {
                return $rows['en'][$group][$key];
            }
            $english = trans("{$group}.{$key}", [], 'en');
            if (is_string($english) && $english !== "{$group}.{$key}") {
                return $english;
            }
        }

        return $default ?? "{$group}.{$key}";
    }

    /**
     * Lang-file group array with DB overrides merged in (dot keys nested).
     *
     * @return array<string, mixed>
     */
    public function allForGroup(string $locale, string $group): array
    {
        $base = trans($group, [], $locale);
        $base = is_array($base) ? $base : [];

        foreach ($this->rows()[$locale][$group] ?? [] as $key => $value) {
            Arr::set($base, $key, $value);
        }

        return $base;
    }

    /** @return list<array{locale: string, group: string, key: string, value: string}> */
    public function list(?string $locale = null, ?string $group = null): array
    {
        return Translation::query()
            ->when($locale, fn ($q) => $q->where('locale', $locale))
            ->when($group, fn ($q) => $q->where('group', $group))
            ->orderBy('locale')->orderBy('group')->orderBy('key')
            ->get()
            ->map(fn (Translation $t) => [
                'locale' => $t->locale,
                'group' => $t->group,
                'key' => $t->key,
                'value' => $t->value,
            ])
            ->all();
    }

    public function set(
        string $locale,
        string $group,
        string $key,
        string $value,
        ?User $actor = null,
        ?Request $request = null,
    ): Translation {
        $translation = Translation::query()->firstOrNew([
            'locale' => $locale, 'group' => $group, 'key' => $key,
        ]);
        $old = $translation->exists ? $translation->value : null;
        $translation->value = $value;
        $translation->save();

        $this->forgetCache();
        $this->audit->log(
            action: 'translations.updated',
            subject: $translation,
            changes: ['locale' => $locale, 'group' => $group, 'key' => $key, 'old' => $old, 'new' => $value],
            actor: $actor,
            request: $request,
        );

        return $translation;
    }

    public function delete(
        string $locale,
        string $group,
        string $key,
        ?User $actor = null,
        ?Request $request = null,
    ): bool {
        $translation = Translation::query()
            ->where('locale', $locale)->where('group', $group)->where('key', $key)
            ->first();

        if ($translation === null) {
            return false;
        }

        $old = $translation->value;
        $translation->delete();
        $this->forgetCache();
        $this->audit->log(
            action: 'translations.deleted',
            subject: $translation,
            changes: ['locale' => $locale, 'group' => $group, 'key' => $key, 'old' => $old, 'new' => null],
            actor: $actor,
            request: $request,
        );

        return true;
    }

    public function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
