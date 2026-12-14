<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Astrology\Models\HoroscopeContent;
use App\Modules\Astrology\Support\Vedic;
use App\Modules\Audit\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Admin editorial horoscope content management (en/ne/hi). */
class HoroscopeAdminController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): Response
    {
        $filters = $request->only(['period', 'sign', 'locale']);
        $contents = HoroscopeContent::query()
            ->when($filters['period'] ?? null, fn ($q, $v) => $q->where('period', $v))
            ->when($filters['sign'] ?? null, fn ($q, $v) => $q->where('sign', $v))
            ->when($filters['locale'] ?? null, fn ($q, $v) => $q->where('locale', $v))
            ->latest('starts_on')
            ->limit(200)
            ->get()
            ->map(fn (HoroscopeContent $c) => $c->toPublicArray())
            ->all();

        return Inertia::render('Admin/Astrology/Horoscope', [
            'contents' => $contents,
            'filters' => $filters,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $content = HoroscopeContent::create($data + ['created_by' => $request->user()->id]);
        $this->audit->log(action: 'horoscope.created', subject: $content, changes: $data, actor: $request->user(), request: $request);

        return back()->with('success', __('app.astrology.admin.horoscope_saved'));
    }

    public function update(Request $request, HoroscopeContent $horoscope): RedirectResponse
    {
        $data = $this->validated($request);
        $horoscope->update($data);
        $this->audit->log(action: 'horoscope.updated', subject: $horoscope, changes: $data, actor: $request->user(), request: $request);

        return back()->with('success', __('app.astrology.admin.horoscope_saved'));
    }

    public function destroy(Request $request, HoroscopeContent $horoscope): RedirectResponse
    {
        $this->audit->log(action: 'horoscope.deleted', subject: $horoscope, changes: $horoscope->toPublicArray(), actor: $request->user(), request: $request);
        $horoscope->delete();

        return back()->with('success', __('app.astrology.admin.horoscope_deleted'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'period' => ['required', Rule::in(HoroscopeContent::PERIODS)],
            'sign' => ['required', Rule::in(Vedic::SIGNS)],
            'locale' => ['required', Rule::in(['en', 'ne', 'hi'])],
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:10000'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'is_published' => ['boolean'],
        ]);
        $data['is_published'] = (bool) ($data['is_published'] ?? false);

        return $data;
    }
}
