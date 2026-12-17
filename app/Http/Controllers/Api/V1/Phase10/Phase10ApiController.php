<?php
namespace App\Http\Controllers\Api\V1\Phase10;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\Web\Phase10\AdminController as WebAdmin;
use App\Modules\Analytics\Services\AnalyticsService;
use App\Modules\Cms\Models\BlogCategory;
use App\Modules\Cms\Models\BlogPost;
use App\Modules\Cms\Models\CmsPage;
use App\Modules\Cms\Models\HomepageBanner;
use App\Modules\Cms\Services\CmsService;
use App\Modules\Cms\Services\SeoService;
use App\Modules\Finance\Exceptions\InsufficientFundsException;
use App\Modules\Marketing\Exceptions\MarketingException;
use App\Modules\Marketing\Models\Membership;
use App\Modules\Marketing\Models\MembershipPlan;
use App\Modules\Marketing\Models\Referral;
use App\Modules\Marketing\Services\CouponEngine;
use App\Modules\Marketing\Services\MembershipService;
use App\Modules\Marketing\Services\ReferralService;
use App\Modules\Notifications\Models\NotificationDelivery;
use App\Modules\Notifications\Services\NotificationDeliveryService;
use App\Modules\Shop\Models\Coupon;
use App\Modules\Support\Models\SupportCategory;
use App\Modules\Support\Models\SupportTicket;
use App\Modules\Support\Services\SupportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** API v1 parity for Phase 10: public CMS/blog/SEO, account, admin. */
class Phase10ApiController extends ApiController
{
    public function __construct(
        private readonly CmsService $cms,
        private readonly SeoService $seo,
        private readonly CouponEngine $coupons,
        private readonly MembershipService $memberships,
        private readonly ReferralService $referrals,
        private readonly SupportService $support,
        private readonly NotificationDeliveryService $notifications,
        private readonly AnalyticsService $analytics,
        private readonly WebAdmin $webAdmin,
    ) {}

    private function guard(callable $fn): JsonResponse
    {
        try {
            return $fn();
        } catch (MarketingException $e) {
            return $this->error($e->errorCode, $e->getMessage(), $e->status);
        } catch (InsufficientFundsException) {
            return $this->error('insufficient_funds', __('app.phase10.membership.insufficient'), 422);
        } catch (\InvalidArgumentException $e) {
            return $this->error('invalid_argument', $e->getMessage(), 422);
        }
    }

    // Public
    public function pages(): JsonResponse
    {
        return $this->success(['pages' => CmsPage::query()->published()->orderBy('sort_order')->get()
            ->map(fn ($p) => CmsService::presentPage($p))->all()]);
    }
    public function page(string $slug): JsonResponse
    {
        $page = CmsPage::query()->published()->where('slug', $slug)->first();
        abort_unless($page, 404);
        return $this->success(['page' => CmsService::presentPage($page)]);
    }
    public function blog(Request $request): JsonResponse
    {
        $this->cms->publishDuePosts();
        $query = BlogPost::query()->public()->with(['category','author','tags'])->latest('published_at');
        if ($request->filled('category')) $query->whereHas('category', fn ($q) => $q->where('slug', $request->string('category')));
        if ($request->filled('tag')) $query->whereHas('tags', fn ($q) => $q->where('slug', $request->string('tag')));
        $posts = $query->paginate($this->perPage($request));
        return $this->success([
            'posts' => collect($posts->items())->map(fn ($p) => CmsService::presentPost($p, full: false))->all(),
            'pagination' => $this->pagination($posts),
            'categories' => BlogCategory::query()->where('is_active', true)->orderBy('sort_order')->get()
                ->map(fn ($c) => ['slug' => $c->slug, 'name' => $c->localized('name')])->all(),
        ]);
    }
    public function blogPost(string $slug): JsonResponse
    {
        $post = BlogPost::query()->public()->with(['category','author','tags'])->where('slug', $slug)->first();
        abort_unless($post, 404);
        $related = BlogPost::query()->public()->with(['category','author','tags'])->where('id', '!=', $post->id)
            ->when($post->category_id, fn ($q) => $q->where('category_id', $post->category_id))
            ->latest('published_at')->limit(3)->get();
        return $this->success(['post' => CmsService::presentPost($post),
            'related' => $related->map(fn ($p) => CmsService::presentPost($p, full: false))->all()]);
    }
    public function homepage(): JsonResponse
    {
        return $this->success($this->cms->homepageContent());
    }
    public function seo(Request $request): JsonResponse
    {
        $path = '/'.trim((string) $request->query('path', '/'), '/');
        $fake = Request::create($path === '/' ? '/' : $path);
        return $this->success(['seo' => $this->seo->metaForRequest($fake),
            'sitemap_url' => url('/sitemap.xml'), 'robots_url' => url('/robots.txt')]);
    }
    public function contact(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => [$request->user() ? 'nullable' : 'required', 'string', 'max:255'],
            'email' => [$request->user() ? 'nullable' : 'required', 'email', 'max:255'],
            'category_id' => ['nullable', 'integer', 'exists:support_categories,id'],
            'subject' => ['required', 'string', 'max:255'], 'message' => ['required', 'string', 'max:5000'],
            'priority' => ['nullable', 'in:low,normal,high,urgent'],
        ]);
        $ticket = $this->support->createTicket($request->user(), [...$data, 'source' => 'api']);
        return $this->success(['ticket' => SupportService::present($ticket)], __('app.phase10.contact.sent'), 201);
    }

    // Account
    public function membershipPlans(): JsonResponse
    {
        return $this->success(['plans' => MembershipPlan::query()->where('is_active', true)->orderBy('sort_order')->get()
            ->map(fn ($p) => MembershipService::presentPlan($p))->all()]);
    }
    public function myMembership(Request $request): JsonResponse
    {
        $current = $this->memberships->activeMembership($request->user());
        return $this->success([
            'current' => $current ? MembershipService::present($current) : null,
            'history' => $request->user()->memberships()->with('plan')->latest('id')->limit(20)->get()
                ->map(fn ($m) => MembershipService::present($m))->all(),
        ]);
    }
    public function purchaseMembership(Request $request): JsonResponse
    {
        $data = $request->validate(['plan_slug' => ['required', 'string'], 'idempotency_key' => ['nullable', 'string', 'max:120'],
            'coupon_code' => ['nullable', 'string', 'max:60']]);
        return $this->guard(function () use ($request, $data) {
            $plan = MembershipPlan::query()->where('slug', $data['plan_slug'])->where('is_active', true)->first();
            abort_unless($plan, 404);
            $m = $this->memberships->purchase($request->user(), $plan, $data['idempotency_key'] ?? (string) Str::uuid(), $data['coupon_code'] ?? null);
            return $this->success(['membership' => MembershipService::present($m)], __('app.phase10.membership.purchased'), 201);
        });
    }
    public function cancelMembership(Request $request, string $uuid): JsonResponse
    {
        $m = Membership::query()->where('uuid', $uuid)->where('user_id', $request->user()->id)->first();
        abort_unless($m, 404);
        return $this->success(['membership' => MembershipService::present($this->memberships->cancel($request->user(), $m))]);
    }
    public function couponQuote(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:60'],
            'scope' => ['required', 'in:'.implode(',', CouponEngine::SCOPES)],
            'gross_paisa' => ['required', 'integer', 'min:0'], 'currency' => ['nullable', 'string', 'max:3']]);
        return $this->guard(function () use ($request, $data) {
            $q = $this->coupons->quote($data['code'], $data['scope'], (int) $data['gross_paisa'], $request->user(), $data['currency'] ?? null);
            return $this->success(['code' => $q['coupon']->code, 'discount_paisa' => $q['discount_paisa'],
                'payable_paisa' => max(0, (int) $data['gross_paisa'] - $q['discount_paisa'])]);
        });
    }
    public function myReferral(Request $request): JsonResponse
    {
        return $this->success(['referral' => $this->referrals->summary($request->user())]);
    }
    public function supportTickets(Request $request): JsonResponse
    {
        $tickets = SupportTicket::query()->where('user_id', $request->user()->id)->with('category')->latest('id')->paginate($this->perPage($request));
        return $this->success(['tickets' => collect($tickets->items())->map(fn ($t) => SupportService::present($t, full: false))->all(),
            'pagination' => $this->pagination($tickets),
            'categories' => SupportCategory::query()->where('is_active', true)->orderBy('sort_order')->get()
                ->map(fn ($c) => ['id' => $c->id, 'slug' => $c->slug, 'name' => $c->localized('name')])->all()]);
    }
    public function supportStore(Request $request): JsonResponse
    {
        $data = $request->validate(['category_id' => ['nullable', 'integer', 'exists:support_categories,id'],
            'subject' => ['required', 'string', 'max:255'], 'message' => ['required', 'string', 'max:5000'],
            'priority' => ['nullable', 'in:low,normal,high,urgent']]);
        $ticket = $this->support->createTicket($request->user(), [...$data, 'source' => 'api']);
        return $this->success(['ticket' => SupportService::present($ticket)], __('app.phase10.support.created'), 201);
    }
    public function supportShow(Request $request, string $uuid): JsonResponse
    {
        $ticket = SupportTicket::query()->where('uuid', $uuid)->where('user_id', $request->user()->id)
            ->with(['category','messages.attachments','messages.user'])->first();
        abort_unless($ticket, 404);
        return $this->success(['ticket' => SupportService::present($ticket)]);
    }
    public function supportReply(Request $request, string $uuid): JsonResponse
    {
        $ticket = SupportTicket::query()->where('uuid', $uuid)->where('user_id', $request->user()->id)->first();
        abort_unless($ticket, 404);
        $data = $request->validate(['message' => ['required', 'string', 'max:5000']]);
        $this->support->reply($request->user(), $ticket, $data['message']);
        return $this->success(['ticket' => SupportService::present($ticket->fresh(['category','messages.attachments','messages.user']))]);
    }
    public function supportRate(Request $request, string $uuid): JsonResponse
    {
        $ticket = SupportTicket::query()->where('uuid', $uuid)->where('user_id', $request->user()->id)->first();
        abort_unless($ticket, 404);
        $data = $request->validate(['rating' => ['required', 'integer', 'min:1', 'max:5'], 'comment' => ['nullable', 'string', 'max:1000']]);
        return $this->success(['ticket' => SupportService::present($this->support->rate($request->user(), $ticket, (int) $data['rating'], $data['comment'] ?? null))]);
    }
    public function notificationPrefs(Request $request): JsonResponse
    {
        return $this->success(['preferences' => $this->notifications->preferencesFor($request->user()),
            'channels' => NotificationDeliveryService::CHANNELS, 'categories' => NotificationDeliveryService::CATEGORIES]);
    }
    public function updateNotificationPrefs(Request $request): JsonResponse
    {
        $data = $request->validate(['preferences' => ['required', 'array'],
            'preferences.*.channel' => ['required', 'in:'.implode(',', NotificationDeliveryService::CHANNELS)],
            'preferences.*.category' => ['required', 'in:'.implode(',', NotificationDeliveryService::CATEGORIES)],
            'preferences.*.enabled' => ['required', 'boolean']]);
        foreach ($data['preferences'] as $pref) {
            $this->notifications->setPreference($request->user(), $pref['channel'], $pref['category'], (bool) $pref['enabled']);
        }
        return $this->success(['preferences' => $this->notifications->preferencesFor($request->user())]);
    }
    public function pushSubscribe(Request $request): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'url', 'max:2000', 'starts_with:https://'], 'keys' => ['required', 'array'], 'keys.p256dh' => ['required', 'string', 'max:255'], 'keys.auth' => ['required', 'string', 'max:255']]);
        $sub = $this->notifications->subscribePush($request->user(), $data['endpoint'], $data['keys'] ?? null, $request->userAgent());
        return $this->success(['id' => $sub->id], null, 201);
    }
    public function pushUnsubscribe(Request $request): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'url', 'max:2000']]);
        return $this->success(['removed' => $this->notifications->unsubscribePush($request->user(), $data['endpoint'])]);
    }

    // Admin
    public function adminPages(): JsonResponse
    {
        return $this->success(['pages' => CmsPage::query()->with('versions')->orderBy('sort_order')->get()
            ->map(fn ($p) => CmsService::presentPage($p, admin: true))->all()]);
    }
    public function adminStorePage(Request $request): JsonResponse
    {
        $data = $request->validate($this->webAdmin->pageRules());
        if (($data['status'] ?? 'draft') === 'published' && ! $request->user()->hasPermission('cms.publish')) abort(403);
        return $this->success(['page' => CmsService::presentPage($this->cms->savePage($request->user(), $data), admin: true)], null, 201);
    }
    public function adminUpdatePage(Request $request, CmsPage $page): JsonResponse
    {
        $data = $request->validate($this->webAdmin->pageRules($page->id));
        return $this->success(['page' => CmsService::presentPage($this->cms->savePage($request->user(), $data, $page), admin: true)]);
    }
    public function adminPublishPage(Request $request, CmsPage $page): JsonResponse
    {
        $data = $request->validate(['legal_reviewed' => ['nullable', 'boolean']]);
        return $this->success(['page' => CmsService::presentPage(
            $this->cms->publishPage($request->user(), $page, (bool) ($data['legal_reviewed'] ?? false)), admin: true)]);
    }
    public function adminBlog(): JsonResponse
    {
        return $this->success(['posts' => BlogPost::query()->with(['category','author','tags'])->latest('id')->limit(200)->get()
            ->map(fn ($p) => CmsService::presentPost($p, admin: true))->all()]);
    }
    public function adminStorePost(Request $request): JsonResponse
    {
        return $this->success(['post' => CmsService::presentPost(
            $this->cms->savePost($request->user(), $request->validate($this->webAdmin->postRules())), admin: true)], null, 201);
    }
    public function adminUpdatePost(Request $request, BlogPost $post): JsonResponse
    {
        return $this->success(['post' => CmsService::presentPost(
            $this->cms->savePost($request->user(), $request->validate($this->webAdmin->postRules($post->id)), $post), admin: true)]);
    }
    public function adminTransitionPost(Request $request, BlogPost $post): JsonResponse
    {
        $data = $request->validate(['to' => ['required', 'in:draft,in_review,approved,published,scheduled,archived'],
            'note' => ['nullable', 'string', 'max:1000'], 'scheduled_at' => ['nullable', 'date']]);
        return $this->guard(fn () => $this->success(['post' => CmsService::presentPost(
            $this->cms->transitionPost($request->user(), $post, $data['to'], $data['note'] ?? null, $data['scheduled_at'] ?? null), admin: true)]));
    }
    public function adminBanners(): JsonResponse
    {
        return $this->success(['banners' => HomepageBanner::query()->orderBy('placement')->orderBy('sort_order')->get()
            ->map(fn ($b) => CmsService::presentBanner($b, admin: true))->all()]);
    }
    public function adminStoreBanner(Request $request): JsonResponse
    {
        return $this->guard(fn () => $this->success(['banner' => CmsService::presentBanner(
            $this->cms->saveBanner($request->user(), $request->validate($this->webAdmin->bannerRules())), admin: true)], null, 201));
    }
    public function adminUpdateBanner(Request $request, HomepageBanner $banner): JsonResponse
    {
        return $this->guard(fn () => $this->success(['banner' => CmsService::presentBanner(
            $this->cms->saveBanner($request->user(), $request->validate($this->webAdmin->bannerRules()), $banner), admin: true)]));
    }
    public function adminDestroyBanner(HomepageBanner $banner): JsonResponse
    {
        $banner->delete();
        return $this->success(null, __('app.phase10.admin.deleted'));
    }
    public function adminCoupons(): JsonResponse
    {
        $coupons = Coupon::query()->withCount('redemptions')
            ->withSum(['redemptions as discount_total' => fn ($q) => $q->where('status', 'applied')], 'discount_paisa')
            ->latest('id')->get();
        return $this->success(['coupons' => $coupons->map(fn ($c) => CouponEngine::present($c))->all()]);
    }
    public function adminStoreCoupon(Request $request): JsonResponse
    {
        return $this->success(['coupon' => CouponEngine::present(
            $this->coupons->saveCoupon($request->user(), $request->validate($this->webAdmin->couponRules())))], null, 201);
    }
    public function adminUpdateCoupon(Request $request, Coupon $coupon): JsonResponse
    {
        return $this->success(['coupon' => CouponEngine::present(
            $this->coupons->saveCoupon($request->user(), $request->validate($this->webAdmin->couponRules($coupon->id)), $coupon))]);
    }
    public function adminReferrals(): JsonResponse
    {
        return $this->success(['referrals' => Referral::query()->with(['referrer','referee'])->latest('id')->limit(200)->get()
            ->map(fn ($r) => ReferralService::present($r))->all()]);
    }
    public function adminApproveReferral(Request $request, Referral $referral): JsonResponse
    {
        return $this->guard(fn () => $this->success(['referral' => ReferralService::present(
            $this->referrals->reward($referral, 'admin_approved', null, $request->user())->load(['referrer','referee']))]));
    }
    public function adminVoidReferral(Request $request, Referral $referral): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        return $this->success(['referral' => ReferralService::present($this->referrals->void($request->user(), $referral, $data['reason']))]);
    }
    public function adminMemberships(): JsonResponse
    {
        return $this->success([
            'plans' => MembershipPlan::query()->orderBy('sort_order')->get()->map(fn ($p) => MembershipService::presentPlan($p))->all(),
            'members' => Membership::query()->with(['plan','user'])->latest('id')->limit(100)->get()
                ->map(fn ($m) => MembershipService::present($m))->all(),
        ]);
    }
    public function adminStorePlan(Request $request): JsonResponse
    {
        $plan = MembershipPlan::create($request->validate($this->webAdmin->planRules()));
        return $this->success(['plan' => MembershipService::presentPlan($plan)], null, 201);
    }
    public function adminUpdatePlan(Request $request, MembershipPlan $plan): JsonResponse
    {
        $plan->update($request->validate($this->webAdmin->planRules($plan->id)));
        return $this->success(['plan' => MembershipService::presentPlan($plan->fresh())]);
    }
    public function adminSupport(Request $request): JsonResponse
    {
        $query = SupportTicket::query()->with(['category','user','assignee'])->latest('id');
        if ($request->filled('status')) $query->where('status', $request->string('status'));
        $tickets = $query->paginate($this->perPage($request));
        return $this->success(['tickets' => collect($tickets->items())->map(fn ($t) => SupportService::present($t, staff: true, full: false))->all(),
            'pagination' => $this->pagination($tickets)]);
    }
    public function adminSupportShow(string $uuid): JsonResponse
    {
        $ticket = SupportTicket::query()->where('uuid', $uuid)->with(['category','user','assignee','messages.attachments','messages.user'])->first();
        abort_unless($ticket, 404);
        return $this->success(['ticket' => SupportService::present($ticket, staff: true)]);
    }
    public function adminSupportReply(Request $request, string $uuid): JsonResponse
    {
        $ticket = SupportTicket::query()->where('uuid', $uuid)->first();
        abort_unless($ticket, 404);
        $data = $request->validate(['message' => ['required', 'string', 'max:5000'], 'is_internal' => ['nullable', 'boolean']]);
        $this->support->reply($request->user(), $ticket, $data['message'], (bool) ($data['is_internal'] ?? false));
        return $this->success(['ticket' => SupportService::present($ticket->fresh(['category','user','assignee','messages.attachments','messages.user']), staff: true)]);
    }
    public function adminSupportUpdate(Request $request, string $uuid): JsonResponse
    {
        $ticket = SupportTicket::query()->where('uuid', $uuid)->first();
        abort_unless($ticket, 404);
        $data = $request->validate(['status' => ['nullable', 'in:open,pending,in_progress,resolved,closed'],
            'priority' => ['nullable', 'in:low,normal,high,urgent'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'category_id' => ['nullable', 'integer', 'exists:support_categories,id']]);
        return $this->success(['ticket' => SupportService::present($this->support->updateTicket($request->user(), $ticket, $data), staff: true)]);
    }
    public function adminAnalytics(Request $request): JsonResponse
    {
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        return $this->success(['analytics' => $this->analytics->overview($data['from'] ?? null, $data['to'] ?? null)]);
    }
    public function adminDeliveries(Request $request): JsonResponse
    {
        $query = NotificationDelivery::query()->latest('id');
        if ($request->filled('status')) $query->where('status', $request->string('status'));
        if ($request->filled('channel')) $query->where('channel', $request->string('channel'));
        $rows = $query->paginate($this->perPage($request));
        return $this->success(['deliveries' => collect($rows->items())->map(fn ($d) => NotificationDeliveryService::presentDelivery($d))->all(),
            'pagination' => $this->pagination($rows),
            'channel_status' => collect(NotificationDeliveryService::CHANNELS)
                ->mapWithKeys(fn ($c) => [$c => $this->notifications->channelConfigured($c)])->all()]);
    }
    public function adminRetryDelivery(NotificationDelivery $delivery): JsonResponse
    {
        return $this->success(['delivery' => NotificationDeliveryService::presentDelivery($this->notifications->retry($delivery))]);
    }
}
