<?php

namespace App\Http\Controllers\Web\Admin;

use App\Modules\Localization\Models\Translation;
use App\Modules\Localization\Services\TranslationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Browse lang-file keys per locale/group, edit DB overrides, remove an
 * override to fall back to the file value. Writes go through
 * TranslationService (audit-logged, cache-busting).
 */
class TranslationController extends AdminController
{
    public const GROUPS = ['app', 'auth'];

    public function __construct(private readonly TranslationService $translations) {}

    public function index(Request $request): Response
    {
        $filters = [
            'locale' => in_array($request->query('locale'), config('askastro.locales', []), true)
                ? (string) $request->query('locale') : app()->getLocale(),
            'group' => in_array($request->query('group'), self::GROUPS, true)
                ? (string) $request->query('group') : 'app',
            'search' => trim((string) $request->query('search', '')),
            'source' => (string) $request->query('source', ''),
        ];

        $file = trans($filters['group'], [], $filters['locale']);
        $flat = Arr::dot(is_array($file) ? $file : []);
        $overrides = Translation::query()
            ->where('locale', $filters['locale'])->where('group', $filters['group'])
            ->pluck('value', 'key')->all();

        $rows = collect($flat)
            ->map(fn ($value, string $key) => [
                'key' => $key,
                'file_value' => is_string($value) ? $value : (string) json_encode($value),
                'override_value' => $overrides[$key] ?? null,
                'effective_value' => $overrides[$key] ?? (is_string($value) ? $value : ''),
                'source' => isset($overrides[$key]) ? 'database' : 'file',
            ])
            ->when($filters['search'] !== '', fn ($c) => $c->filter(
                fn (array $row) => str_contains(strtolower($row['key']), strtolower($filters['search']))
                    || str_contains(strtolower($row['effective_value']), strtolower($filters['search'])),
            ))
            ->when(in_array($filters['source'], ['database', 'file'], true),
                fn ($c) => $c->where('source', $filters['source']))
            ->values();

        $perPage = $this->perPage($request);
        $page = max((int) $request->query('page', 1), 1);
        $paginator = new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(),
            $rows->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return Inertia::render('Admin/Translations/Index', [
            'translations' => $this->paginated($paginator, fn (array $row) => ['id' => $row['key'], ...$row]),
            'filters' => $filters,
            'locales' => config('askastro.locale_names', []),
            'groups' => self::GROUPS,
            'canUpdate' => $request->user()->hasPermission('translations.update'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'locale' => ['required', Rule::in(config('askastro.locales', ['en']))],
            'group' => ['required', Rule::in(self::GROUPS)],
            'key' => ['required', 'string', 'max:255'],
            'value' => ['required', 'string', 'max:5000'],
        ]);

        $this->translations->set(
            $data['locale'], $data['group'], $data['key'], $data['value'],
            actor: $request->user(), request: $request,
        );

        return back()->with('success', __('app.admin.translation_saved'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'locale' => ['required', Rule::in(config('askastro.locales', ['en']))],
            'group' => ['required', Rule::in(self::GROUPS)],
            'key' => ['required', 'string', 'max:255'],
        ]);

        $deleted = $this->translations->delete(
            $data['locale'], $data['group'], $data['key'],
            actor: $request->user(), request: $request,
        );

        return back()->with(
            $deleted ? 'success' : 'error',
            __($deleted ? 'app.admin.translation_override_removed' : 'app.admin.no_results'),
        );
    }
}
