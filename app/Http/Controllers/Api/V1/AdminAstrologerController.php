<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Web\Admin\AstrologerAdminController;
use App\Modules\Astrologers\Models\AstrologerDocument;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Astrologers\Models\PricingRule;
use App\Modules\Astrologers\Models\Specialization;
use App\Modules\Astrologers\Services\AstrologerPresenter;
use App\Modules\Astrologers\Services\AstrologerProfileService;
use App\Modules\Audit\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Admin verification + specializations + pricing rules API (parity with web). */
class AdminAstrologerController extends ApiController
{
    public function __construct(
        private readonly AstrologerProfileService $profiles,
        private readonly AstrologerPresenter $presenter,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = AstrologerProfile::query()->with(['user', 'specializations', 'languages', 'country']);
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('q')) {
            $term = $this->like((string) $request->query('q'));
            $query->where(fn ($q) => $q->where('display_name', 'like', $term)
                ->orWhereHas('user', fn ($u) => $u->where('email', 'like', $term)));
        }
        $paginator = $query->latest('submitted_at')->latest('id')->paginate($this->perPage($request));

        return $this->success([
            'astrologers' => collect($paginator->items())->map(fn ($p) => [
                ...$this->presenter->card($p), 'email' => $p->user?->email,
            ])->all(),
            'pagination' => $this->pagination($paginator),
        ]);
    }

    public function show(AstrologerProfile $astrologer): JsonResponse
    {
        $astrologer->load(['user', 'statusLogs.actor']);

        return $this->success([
            'astrologer' => [...$this->presenter->own($astrologer), 'email' => $astrologer->user?->email],
            'history' => $astrologer->statusLogs->map(fn ($log) => [
                'id' => $log->id, 'from_status' => $log->from_status, 'to_status' => $log->to_status,
                'actor' => $log->actor?->name, 'reason' => $log->reason,
                'created_at' => $log->created_at?->toIso8601String(),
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

    public function approve(Request $request, AstrologerProfile $astrologer): JsonResponse
    {
        $profile = $this->profiles->approve($astrologer, $request->user());

        return $this->success(['astrologer' => $this->presenter->own($profile)]);
    }

    public function reject(Request $request, AstrologerProfile $astrologer): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);

        return $this->success(['astrologer' => $this->presenter->own(
            $this->profiles->reject($astrologer, $request->user(), $data['reason']))]);
    }

    public function requestCorrections(Request $request, AstrologerProfile $astrologer): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);

        return $this->success(['astrologer' => $this->presenter->own(
            $this->profiles->requestCorrections($astrologer, $request->user(), $data['reason']))]);
    }

    public function suspend(Request $request, AstrologerProfile $astrologer): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);

        return $this->success(['astrologer' => $this->presenter->own(
            $this->profiles->suspend($astrologer, $request->user(), $data['reason']))]);
    }

    public function reactivate(Request $request, AstrologerProfile $astrologer): JsonResponse
    {
        return $this->success(['astrologer' => $this->presenter->own(
            $this->profiles->reactivate($astrologer, $request->user()))]);
    }

    // Specializations
    public function specializations(): JsonResponse
    {
        return $this->success(['specializations' => Specialization::query()->orderBy('sort_order')->get()->all()]);
    }

    public function storeSpecialization(Request $request): JsonResponse
    {
        $spec = Specialization::create($this->validateSpecialization($request));
        $this->audit->log('specialization.created', $spec, null, null, $request->user());

        return $this->success(['specialization' => $spec], null, 201);
    }

    public function updateSpecialization(Request $request, Specialization $specialization): JsonResponse
    {
        $specialization->update($this->validateSpecialization($request, $specialization->id));
        $this->audit->log('specialization.updated', $specialization, null, null, $request->user());

        return $this->success(['specialization' => $specialization]);
    }

    public function destroySpecialization(Request $request, Specialization $specialization): JsonResponse
    {
        $this->audit->log('specialization.deleted', $specialization, null, null, $request->user());
        $specialization->delete();

        return $this->success(['deleted' => true]);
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

    // Pricing rules
    public function pricingRules(): JsonResponse
    {
        $web = app(AstrologerAdminController::class);

        return $this->success(['rules' => PricingRule::query()->with(['country', 'profile'])
            ->orderBy('scope')->orderByDesc('priority')->get()
            ->map(fn ($r) => $web->ruleArray($r))->all()]);
    }

    public function storePricingRule(Request $request): JsonResponse
    {
        $rule = PricingRule::create($this->validatePricingRule($request));
        $this->audit->log('pricing_rule.created', $rule, null, null, $request->user());

        return $this->success(['rule' => app(AstrologerAdminController::class)->ruleArray($rule->load(['country', 'profile']))], null, 201);
    }

    public function updatePricingRule(Request $request, PricingRule $pricingRule): JsonResponse
    {
        $pricingRule->update($this->validatePricingRule($request));
        $this->audit->log('pricing_rule.updated', $pricingRule, null, null, $request->user());

        return $this->success(['rule' => app(AstrologerAdminController::class)->ruleArray($pricingRule->load(['country', 'profile']))]);
    }

    public function destroyPricingRule(Request $request, PricingRule $pricingRule): JsonResponse
    {
        $this->audit->log('pricing_rule.deleted', $pricingRule, null, null, $request->user());
        $pricingRule->delete();

        return $this->success(['deleted' => true]);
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
}
