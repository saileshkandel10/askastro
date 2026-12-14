<?php

namespace App\Http\Controllers\Api\V1;

use App\Modules\Astrologers\Models\AstrologerDocument;
use App\Modules\Astrologers\Models\AstrologerFavorite;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Astrologers\Models\SlotReservation;
use App\Modules\Astrologers\Models\Specialization;
use App\Modules\Astrologers\Services\AstrologerPresenter;
use App\Modules\Astrologers\Services\AstrologerProfileService;
use App\Modules\Astrologers\Services\AvailabilityEngine;
use App\Modules\Astrologers\Services\MarketplaceService;
use App\Modules\Astrologers\Services\ReservationService;
use App\Modules\Audit\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Public marketplace + own application/dashboard + reservations API. */
class AstrologerApiController extends ApiController
{
    public function __construct(
        private readonly MarketplaceService $marketplace,
        private readonly AstrologerPresenter $presenter,
        private readonly AstrologerProfileService $profiles,
        private readonly AvailabilityEngine $availability,
        private readonly ReservationService $reservations,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->only([
            'q', 'specialization', 'language', 'online', 'service',
            'min_price', 'max_price', 'min_rating', 'min_experience', 'country_id', 'sort',
        ]);
        $paginator = $this->marketplace->search($filters, $this->perPage($request));

        return $this->success([
            'astrologers' => collect($paginator->items())
                ->map(fn ($p) => $this->presenter->card($p, $request->user()))->all(),
            'pagination' => $this->pagination($paginator),
        ]);
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $profile = $this->marketplace->findPublicBySlug($slug);
        if ($profile === null) {
            return $this->error('not_found', __('app.astrologer.not_available'), 404);
        }
        $reviews = $profile->publishedReviews()->with('customer')->latest()->paginate($this->perPage($request));

        return $this->success([
            'astrologer' => $this->presenter->card($profile, $request->user()),
            'next_slots' => $this->availability->nextSlots($profile, 8, $this->timezone($request)),
            'reviews' => collect($reviews->items())->map(fn ($r) => [
                'id' => $r->id, 'rating' => $r->rating, 'title' => $r->title, 'body' => $r->body,
                'customer_name' => $r->customer?->name, 'created_at' => $r->created_at?->toIso8601String(),
            ])->all(),
            'reviews_pagination' => $this->pagination($reviews),
        ]);
    }

    public function specializations(): JsonResponse
    {
        return $this->success([
            'specializations' => Specialization::query()->where('is_active', true)
                ->orderBy('sort_order')->get()
                ->map(fn ($s) => ['slug' => $s->slug, 'name' => $s->localizedName(), 'icon' => $s->icon])->all(),
        ]);
    }

    public function slots(Request $request, string $slug): JsonResponse
    {
        $profile = $this->marketplace->findPublicBySlug($slug);
        if ($profile === null) {
            return $this->error('not_found', __('app.astrologer.not_available'), 404);
        }
        $data = $request->validate([
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
            'timezone' => ['sometimes', 'timezone'],
        ]);
        $from = isset($data['from']) ? CarbonImmutable::parse($data['from']) : now();
        $to = isset($data['to']) ? CarbonImmutable::parse($data['to']) : now()->addDays(14);

        return $this->success([
            'slots' => $this->availability->slots($profile, $from, $to, $this->timezone($request)),
        ]);
    }

    private function timezone(Request $request): string
    {
        $tz = (string) $request->query('timezone', 'Asia/Kathmandu');

        return in_array($tz, timezone_identifiers_list(), true) ? $tz : 'Asia/Kathmandu';
    }

    // ---- Authenticated ----

    public function toggleFavorite(Request $request, string $slug): JsonResponse
    {
        $profile = $this->marketplace->findPublicBySlug($slug);
        if ($profile === null) {
            return $this->error('not_found', __('app.astrologer.not_available'), 404);
        }
        $existing = AstrologerFavorite::query()
            ->where('user_id', $request->user()->id)
            ->where('astrologer_profile_id', $profile->id)->first();
        if ($existing) {
            $existing->delete();

            return $this->success(['is_favorite' => false]);
        }
        AstrologerFavorite::create([
            'user_id' => $request->user()->id, 'astrologer_profile_id' => $profile->id,
        ]);

        return $this->success(['is_favorite' => true]);
    }

    public function favorites(Request $request): JsonResponse
    {
        $profiles = AstrologerFavorite::query()->where('user_id', $request->user()->id)
            ->with(['profile.specializations', 'profile.languages', 'profile.pricing', 'profile.country', 'profile.user'])
            ->latest()->get()->map(fn ($f) => $f->profile)
            ->filter(fn ($p) => $p && $p->isPublic())
            ->map(fn ($p) => $this->presenter->card($p, $request->user()))->values()->all();

        return $this->success(['astrologers' => $profiles]);
    }

    public function myApplication(Request $request): JsonResponse
    {
        $profile = $this->profiles->draftFor($request->user());
        $this->profiles->refreshCompletion($profile);

        return $this->success(['profile' => $this->presenter->own($profile)]);
    }

    public function updateMyApplication(Request $request): JsonResponse
    {
        $profile = $this->profiles->draftFor($request->user());
        abort_unless(in_array($profile->status, ['draft', 'corrections_requested', 'rejected', 'approved'], true), 403);
        $data = $request->validate(AstrologerProfileService::profileRules());
        $profile = $this->profiles->updateProfile($profile, $data, $request->ip(), $request->userAgent());

        return $this->success(['profile' => $this->presenter->own($profile)]);
    }

    public function submitMyApplication(Request $request): JsonResponse
    {
        $profile = $this->profiles->draftFor($request->user());
        if ($request->hasAny(array_keys(AstrologerProfileService::profileRules()))) {
            $data = $request->validate(AstrologerProfileService::profileRules());
            $profile = $this->profiles->updateProfile($profile, $data, $request->ip(), $request->userAgent());
        }
        $profile = $this->profiles->submit($profile->refresh(), $request->user());

        return $this->success(['profile' => $this->presenter->own($profile)]);
    }

    public function storeDocument(Request $request): JsonResponse
    {
        $profile = $this->profiles->draftFor($request->user());
        abort_unless(in_array($profile->status, ['draft', 'corrections_requested', 'rejected', 'approved'], true), 403);
        $data = $request->validate([
            'type' => ['required', 'in:certificate,identity,payout_proof,other'],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
        ]);
        $file = $request->file('file');
        $document = $profile->documents()->create([
            'type' => $data['type'],
            'original_name' => $file->getClientOriginalName(),
            'path' => $file->store('astrologer-documents/'.$profile->id, 'local'),
            'mime_type' => $file->getMimeType(),
            'size_bytes' => $file->getSize(),
            'verification_status' => 'pending',
        ]);
        $this->audit->log('astrologer.document_uploaded', $document, null, ['type' => $data['type']], $request->user());
        $this->profiles->refreshCompletion($profile);

        return $this->success(['document' => [
            'id' => $document->id, 'type' => $document->type,
            'original_name' => $document->original_name,
            'verification_status' => $document->verification_status,
        ]], null, 201);
    }

    public function downloadDocument(Request $request, AstrologerDocument $document): StreamedResponse
    {
        $profile = $this->profiles->draftFor($request->user());
        abort_unless($document->astrologer_profile_id === $profile->id, 403);
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return Storage::disk('local')->download($document->path, $document->original_name);
    }

    public function setOnlineStatus(Request $request): JsonResponse
    {
        $profile = $this->profiles->draftFor($request->user());
        abort_unless($request->user()->hasRole('astrologer') && $profile->status === 'approved', 403);
        $data = $request->validate(['online_status' => ['required', 'in:online,busy,offline']]);
        $profile = $this->profiles->setOnlineStatus($profile, $data['online_status']);

        return $this->success(['online_status' => $profile->online_status]);
    }

    public function updateAvailability(Request $request): JsonResponse
    {
        $profile = $this->profiles->draftFor($request->user());
        abort_unless($request->user()->hasRole('astrologer') && $profile->status === 'approved', 403);
        $data = $request->validate([
            'timezone' => ['sometimes', 'timezone'],
            'schedule' => ['sometimes', 'array'],
            'schedule.slot_duration_minutes' => ['sometimes', 'integer', 'in:15,20,30,45,60,90'],
            'schedule.buffer_minutes' => ['sometimes', 'integer', 'min:0', 'max:120'],
            'schedule.minimum_notice_minutes' => ['sometimes', 'integer', 'min:0', 'max:10080'],
            'schedule.max_advance_days' => ['sometimes', 'integer', 'min:1', 'max:90'],
            'windows' => ['sometimes', 'array', 'max:100'],
            'windows.*.weekday' => ['required_with:windows', 'integer', 'min:0', 'max:6'],
            'windows.*.start_time' => ['required_with:windows', 'date_format:H:i'],
            'windows.*.end_time' => ['required_with:windows', 'date_format:H:i'],
            'windows.*.is_break' => ['sometimes', 'boolean'],
            'exceptions' => ['sometimes', 'array', 'max:100'],
            'exceptions.*.date' => ['required_with:exceptions', 'date'],
            'exceptions.*.type' => ['required_with:exceptions', 'in:holiday,custom,break'],
            'exceptions.*.start_time' => ['nullable', 'date_format:H:i'],
            'exceptions.*.end_time' => ['nullable', 'date_format:H:i'],
            'exceptions.*.reason' => ['nullable', 'string', 'max:255'],
        ]);
        if (! empty($data['timezone'])) {
            $profile->forceFill(['timezone' => $data['timezone']])->save();
        }
        if (isset($data['schedule'])) {
            $profile->schedule()->updateOrCreate([], $data['schedule']);
        }
        if (array_key_exists('windows', $data)) {
            $profile->availability()->delete();
            foreach ($data['windows'] ?? [] as $window) {
                $profile->availability()->create([
                    'weekday' => $window['weekday'], 'start_time' => $window['start_time'],
                    'end_time' => $window['end_time'], 'timezone' => $profile->timezone,
                    'is_break' => $window['is_break'] ?? false,
                ]);
            }
        }
        if (array_key_exists('exceptions', $data)) {
            $profile->exceptions()->delete();
            foreach ($data['exceptions'] ?? [] as $exception) {
                $profile->exceptions()->create([
                    'date' => $exception['date'], 'type' => $exception['type'],
                    'start_time' => $exception['start_time'] ?? null,
                    'end_time' => $exception['end_time'] ?? null,
                    'timezone' => $profile->timezone, 'reason' => $exception['reason'] ?? null,
                ]);
            }
        }

        return $this->success(['profile' => $this->presenter->own($profile->refresh())]);
    }

    public function reserve(Request $request, string $slug): JsonResponse
    {
        $profile = AstrologerProfile::query()->where('slug', $slug)->first();
        if ($profile === null) {
            return $this->error('not_found', __('app.astrologer.not_available'), 404);
        }
        $data = $request->validate([
            'service' => ['required', 'in:chat,audio,video'],
            'starts_at' => ['required', 'date'],
            'country_id' => ['sometimes', 'nullable', 'exists:countries,id'],
        ]);
        $reservation = $this->reservations->reserve(
            $request->user(), $profile, $data['service'], $data['starts_at'], $data['country_id'] ?? null,
        );

        return $this->success(['reservation' => $this->reservationArray($reservation)], null, 201);
    }

    public function myReservations(Request $request): JsonResponse
    {
        $query = SlotReservation::query()->with(['profile', 'pricingSnapshot'])->orderByDesc('starts_at');
        if ($request->query('as') === 'astrologer') {
            $profile = $this->profiles->draftFor($request->user());
            $query->where('astrologer_profile_id', $profile->id);
        } else {
            $query->where('customer_id', $request->user()->id);
        }
        $paginator = $query->paginate($this->perPage($request));

        return $this->success([
            'reservations' => collect($paginator->items())->map(fn ($r) => $this->reservationArray($r))->all(),
            'pagination' => $this->pagination($paginator),
        ]);
    }

    public function cancelReservation(Request $request, SlotReservation $reservation): JsonResponse
    {
        $reservation = $this->reservations->cancel($request->user(), $reservation);

        return $this->success(['reservation' => $this->reservationArray($reservation)]);
    }

    public function notifications(Request $request): JsonResponse
    {
        $paginator = $request->user()->notifications()->paginate($this->perPage($request));

        return $this->success([
            'notifications' => collect($paginator->items())->map(fn ($n) => [
                'id' => $n->id, 'data' => $n->data,
                'read_at' => $n->read_at?->toIso8601String(),
                'created_at' => $n->created_at?->toIso8601String(),
            ])->all(),
            'pagination' => $this->pagination($paginator),
        ]);
    }

    public function markNotificationsRead(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return $this->success(['unread' => 0]);
    }

    private function reservationArray(SlotReservation $r): array
    {
        return [
            'id' => $r->id, 'service' => $r->service, 'status' => $r->status,
            'astrologer_profile_id' => $r->astrologer_profile_id,
            'astrologer_slug' => $r->profile?->slug,
            'customer_id' => $r->customer_id,
            'starts_at_utc' => $r->starts_at->setTimezone('UTC')->toIso8601String(),
            'ends_at_utc' => $r->ends_at->setTimezone('UTC')->toIso8601String(),
            'pricing_snapshot' => $r->pricingSnapshot ? [
                'rate_paisa' => $r->pricingSnapshot->rate_paisa,
                'currency' => $r->pricingSnapshot->currency,
                'commission_percent' => (float) $r->pricingSnapshot->commission_percent,
                'resolved_scope' => $r->pricingSnapshot->resolved_scope,
            ] : null,
        ];
    }
}
