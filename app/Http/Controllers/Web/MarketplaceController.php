<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Services\PublicDataCache;
use App\Modules\Astrologers\Models\AstrologerFavorite;
use App\Modules\Astrologers\Models\Specialization;
use App\Modules\Astrologers\Services\AstrologerPresenter;
use App\Modules\Astrologers\Services\AvailabilityEngine;
use App\Modules\Astrologers\Services\MarketplaceService;
use App\Modules\Consultations\Services\ConsultationPresenter;
use App\Modules\Consultations\Support\ConsultationConfig;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Platform\Models\Country;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MarketplaceController extends Controller
{
    public function __construct(
        private readonly MarketplaceService $marketplace,
        private readonly AstrologerPresenter $presenter,
        private readonly AvailabilityEngine $availability,
        private readonly ConsultationConfig $consultationConfig,
        private readonly ConsultationPresenter $consultationPresenter,
        private readonly WalletService $wallets,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->only([
            'q', 'specialization', 'language', 'online', 'service',
            'min_price', 'max_price', 'min_rating', 'min_experience', 'country_id', 'sort',
        ]);
        // UI sends NPR; engine filters in paisa.
        foreach (['min_price', 'max_price'] as $key) {
            if (isset($filters[$key]) && $filters[$key] !== '') {
                $filters[$key] = (int) round(((float) $filters[$key]) * 100);
            }
        }
        $paginator = $this->marketplace->search($filters, 12);
        $viewer = $request->user();

        return Inertia::render('Astrologers/Index', [
            'astrologers' => collect($paginator->items())->map(fn ($p) => $this->presenter->card($p, $viewer))->all(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
                'links' => $paginator->linkCollection()->all(),
            ],
            'filters' => $request->only([
                'q', 'specialization', 'language', 'online', 'service',
                'min_price', 'max_price', 'min_rating', 'min_experience', 'country_id', 'sort',
            ]),
            'specializations' => PublicDataCache::specializations()
                ->map(fn ($s) => ['slug' => $s->slug, 'name' => $s->localizedName()])->all(),
            'countries' => PublicDataCache::countries()->all(),
            'languages' => $this->languageOptions(),
        ]);
    }

    public function show(Request $request, string $slug): Response
    {
        $profile = $this->marketplace->findPublicBySlug($slug);
        abort_if($profile === null, 404);
        $viewerTz = $request->query('timezone', 'Asia/Kathmandu');
        if (! in_array($viewerTz, timezone_identifiers_list(), true)) {
            $viewerTz = 'Asia/Kathmandu';
        }
        $reviews = $profile->publishedReviews()->with('customer')->latest()->paginate(10);

        return Inertia::render('Astrologers/Show', [
            'astrologer' => $this->presenter->card($profile, $request->user()),
            'next_slots' => $this->availability->nextSlots($profile, 8, $viewerTz),
            'viewer_timezone' => $viewerTz,
            'reviews' => collect($reviews->items())->map(fn ($r) => [
                'id' => $r->id, 'rating' => $r->rating, 'title' => $r->title, 'body' => $r->body,
                'customer_name' => $r->customer?->name,
                'created_at' => $r->created_at?->toDateString(),
            ])->all(),
            'reviews_pagination' => [
                'current_page' => $reviews->currentPage(), 'last_page' => $reviews->lastPage(),
                'total' => $reviews->total(), 'links' => $reviews->linkCollection()->all(),
            ],
            // Phase 4 consultation actions (rates are in astrologer.rates).
            // wallet is null for guests; balances are server truth only.
            'consultation_actions' => $this->consultationActions($request, $profile),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function consultationActions(Request $request, $profile): array
    {
        $viewer = $request->user();
        $wallet = $viewer ? $this->wallets->customerWallet($viewer) : null;

        return [
            'agora_configured' => $this->consultationConfig->agoraConfigured(),
            'free_intro' => $this->consultationPresenter->freeIntro($viewer, $profile),
            'is_own_profile' => $viewer !== null && $viewer->id === $profile->user_id,
            'online_status' => $profile->online_status,
            'wallet' => $wallet ? [
                'available_paisa' => (int) $wallet->available_paisa,
                'promo_paisa' => (int) $wallet->promo_paisa,
                'reserved_paisa' => (int) $wallet->reserved_paisa,
                'currency' => $wallet->currency,
            ] : null,
        ];
    }

    public function toggleFavorite(Request $request, string $slug): RedirectResponse
    {
        $profile = $this->marketplace->findPublicBySlug($slug);
        abort_if($profile === null, 404);
        $existing = AstrologerFavorite::query()
            ->where('user_id', $request->user()->id)
            ->where('astrologer_profile_id', $profile->id)->first();
        if ($existing) {
            $existing->delete();
        } else {
            AstrologerFavorite::create([
                'user_id' => $request->user()->id,
                'astrologer_profile_id' => $profile->id,
            ]);
        }

        return back()->with('success', __('app.astrologer.saved'));
    }

    public function favorites(Request $request): Response
    {
        $profiles = AstrologerFavorite::query()
            ->where('user_id', $request->user()->id)
            ->with(['profile.specializations', 'profile.languages', 'profile.pricing', 'profile.country', 'profile.user'])
            ->latest()->limit(100)->get() // Phase 11 pagination audit cap
            ->map(fn ($f) => $f->profile)
            ->filter(fn ($p) => $p && $p->isPublic())
            ->map(fn ($p) => $this->presenter->card($p, $request->user()))
            ->values()->all();

        return Inertia::render('Astrologers/Favorites', ['astrologers' => $profiles]);
    }

    /** @return list<array{code: string, name: string}> */
    public static function languageOptions(): array
    {
        return [
            ['code' => 'en', 'name' => 'English'],
            ['code' => 'ne', 'name' => 'नेपाली'],
            ['code' => 'hi', 'name' => 'हिन्दी'],
            ['code' => 'mai', 'name' => 'मैथिली'],
            ['code' => 'new', 'name' => 'नेपाल भाषा'],
            ['code' => 'sa', 'name' => 'संस्कृतम्'],
        ];
    }
}
