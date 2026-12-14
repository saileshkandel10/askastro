<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Astrologers\Models\AstrologerDocument;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Astrologers\Models\PricingRule;
use App\Modules\Astrologers\Models\Specialization;
use App\Modules\Astrologers\Services\AstrologerPresenter;
use App\Modules\Astrologers\Services\AstrologerProfileService;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Platform\Models\Country;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Admin verification queue, specializations and pricing rules. */
class AstrologerAdminController extends Controller
{
    public function __construct(
        private readonly AstrologerProfileService $profiles,
        private readonly AstrologerPresenter $presenter,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): Response
    {
        $query = AstrologerProfile::query()->with(['user', 'specializations', 'languages', 'country']);
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('q')) {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], trim((string) $request->query('q'))).'%';
            $query->where(fn ($q) => $q->where('display_name', 'like', $term)
                ->orWhereHas('user', fn ($u) => $u->where('email', 'like', $term)->orWhere('name', 'like', $term)));
        }
        $paginator = $query->orderByRaw("CASE status WHEN 'pending' THEN 0 ELSE 1 END")
            ->latest('submitted_at')->latest('id')->paginate(15)->withQueryString();

        return Inertia::render('Admin/Astrologers/Index', [
            'astrologers' => collect($paginator->items())->map(fn ($p) => [
                ...$this->presenter->card($p),
                'email' => $p->user?->email,
                'submitted_at' => $p->submitted_at?->toDateString(),
            ])->all(),
            'pagination' => [
                'current_page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(), 'links' => $paginator->linkCollection()->all(),
            ],
            'filters' => $request->only(['status', 'q']),
            'counts' => AstrologerProfile::query()->selectRaw('status, COUNT(*) c')
                ->groupBy('status')->pluck('c', 'status')->all(),
        ]);
    }

    public function show(AstrologerProfile $astrologer): Response
    {
        $astrologer->load(['user', 'statusLogs.actor', 'documents.reviewer']);

        return Inertia::render('Admin/Astrologers/Show', [
            'astrologer' => [
                ...$this->presenter->own($astrologer),
                'email' => $astrologer->user?->email,
                'phone' => $astrologer->user?->phone,
            ],
            'history' => $astrologer->statusLogs->map(fn ($log) => [
                'id' => $log->id, 'from_status' => $log->from_status, 'to_status' => $log->to_status,
                'actor' => $log->actor?->name, 'reason' => $log->reason,
                'created_at' => $log->created_at?->toDateTimeString(),
            ])->all(),
        ]);
    }

    public function document(Request $request, AstrologerDocument $document): StreamedResponse
    {
        abort_unless(Storage::disk('local')->exists($document->path), 404);
        $this->audit->log('astrologer.document_viewed', $document, null, [
            'astrologer_profile_id' => $document->astrologer_profile_id, 'type' => $document->type,
        ], $request->user());

        return Storage::disk('local')->response($document->path, $document->original_name);
    }

    public function approve(Request $request, AstrologerProfile $astrologer): RedirectResponse
    {
        $this->profiles->approve($astrologer, $request->user());

        return back()->with('success', __('app.astrologer.action_done'));
    }

    public function reject(Request $request, AstrologerProfile $astrologer): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $this->profiles->reject($astrologer, $request->user(), $data['reason']);

        return back()->with('success', __('app.astrologer.action_done'));
    }

    public function requestCorrections(Request $request, AstrologerProfile $astrologer): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $this->profiles->requestCorrections($astrologer, $request->user(), $data['reason']);

        return back()->with('success', __('app.astrologer.action_done'));
    }

    public function suspend(Request $request, AstrologerProfile $astrologer): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $this->profiles->suspend($astrologer, $request->user(), $data['reason']);

        return back()->with('success', __('app.astrologer.action_done'));
    }

    public function reactivate(Request $request, AstrologerProfile $astrologer): RedirectResponse
    {
        $this->profiles->reactivate($astrologer, $request->user());

        return back()->with('success', __('app.astrologer.action_done'));
    }

    // ---- Specializations ----

    public function specializations(): Response
    {
        return Inertia::render('Admin/Astrologers/Specializations', [
            'specializations' => Specialization::query()->orderBy('sort_order')->get()
                ->map(fn ($s) => [
                    'id' => $s->id, 'slug' => $s->slug, 'name_en' => $s->name_en,
                    'name_ne' => $s->name_ne, 'name_hi' => $s->name_hi, 'icon' => $s->icon,
                    'sort_order' => $s->sort_order, 'is_active' => $s->is_active,
                ])->all(),
        ]);
    }

    public function storeSpecialization(Request $request): RedirectResponse
    {
        $data = $this->validateSpecialization($request);
        $spec = Specialization::create($data);
        $this->audit->log('specialization.created', $spec, null, null, $request->user());

        return back()->with('success', __('app.astrologer.action_done'));
    }

    public function updateSpecialization(Request $request, Specialization $specialization): RedirectResponse
    {
        $data = $this->validateSpecialization($request, $specialization->id);
        $specialization->update($data);
        $this->audit->log('specialization.updated', $specialization, null, null, $request->user());

        return back()->with('success', __('app.astrologer.action_done'));
    }

    public function destroySpecialization(Request $request, Specialization $specialization): RedirectResponse
    {
        $this->audit->log('specialization.deleted', $specialization, null, null, $request->user());
        $specialization->delete();

        return back()->with('success', __('app.astrologer.action_done'));
    }

    private function validateSpecialization(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'slug' => ['required', 'string', 'max:100', 'alpha_dash', 'unique:specializations,slug'.($ignoreId ? ",{$ignoreId}" : '')],
            'name_en' => ['required', 'string', 'max:255'],
            'name_ne' => ['nullable', 'string', 'max:255'],
            'name_hi' => ['nullable', 'string', 'max:255'],
            'icon' => ['nullable', 'string', 'max:64'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }

    // ---- Pricing rules ----

    public function pricingRules(): Response
    {
        return Inertia::render('Admin/Astrologers/PricingRules', [
            'rules' => PricingRule::query()->with(['country', 'profile'])->orderBy('scope')->orderByDesc('priority')->get()
                ->map(fn ($r) => $this->ruleArray($r))->all(),
            'countries' => Country::query()->active()->get(['id', 'name', 'iso2'])->all(),
            'astrologers' => AstrologerProfile::query()->where('status', 'approved')
                ->get(['id', 'display_name', 'slug'])->all(),
        ]);
    }

    public function storePricingRule(Request $request): RedirectResponse
    {
        $rule = PricingRule::create($this->validatePricingRule($request));
        $this->audit->log('pricing_rule.created', $rule, null, null, $request->user());

        return back()->with('success', __('app.astrologer.action_done'));
    }

    public function updatePricingRule(Request $request, PricingRule $pricingRule): RedirectResponse
    {
        $pricingRule->update($this->validatePricingRule($request));
        $this->audit->log('pricing_rule.updated', $pricingRule, null, null, $request->user());

        return back()->with('success', __('app.astrologer.action_done'));
    }

    public function destroyPricingRule(Request $request, PricingRule $pricingRule): RedirectResponse
    {
        $this->audit->log('pricing_rule.deleted', $pricingRule, null, null, $request->user());
        $pricingRule->delete();

        return back()->with('success', __('app.astrologer.action_done'));
    }

    private function validatePricingRule(Request $request): array
    {
        $data = $request->validate([
            'scope' => ['required', 'in:global,service,country,astrologer,promotional'],
            'service' => ['nullable', 'in:chat,audio,video'],
            'country_id' => ['nullable', 'exists:countries,id', 'required_if:scope,country'],
            'astrologer_profile_id' => ['nullable', 'exists:astrologer_profiles,id', 'required_if:scope,astrologer'],
            'rate_paisa' => ['required', 'integer', 'min:0'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'priority' => ['sometimes', 'integer'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['sometimes', 'boolean'],
            'name' => ['nullable', 'string', 'max:255'],
        ]);
        $data['currency'] ??= 'NPR';

        return $data;
    }

    public function ruleArray(PricingRule $rule): array
    {
        return [
            'id' => $rule->id, 'scope' => $rule->scope, 'service' => $rule->service,
            'country_id' => $rule->country_id, 'country_name' => $rule->country?->name,
            'astrologer_profile_id' => $rule->astrologer_profile_id,
            'astrologer_name' => $rule->profile?->display_name,
            'rate_paisa' => $rule->rate_paisa, 'currency' => $rule->currency,
            'priority' => $rule->priority, 'is_active' => $rule->is_active, 'name' => $rule->name,
            'starts_at' => $rule->starts_at?->toDateTimeLocalString(),
            'ends_at' => $rule->ends_at?->toDateTimeLocalString(),
        ];
    }
}
