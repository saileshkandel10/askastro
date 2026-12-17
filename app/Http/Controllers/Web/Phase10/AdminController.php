<?php
namespace App\Http\Controllers\Web\Phase10;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Analytics\Services\AnalyticsService;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Cms\Models\BlogCategory;
use App\Modules\Cms\Models\BlogPost;
use App\Modules\Cms\Models\CmsPage;
use App\Modules\Cms\Models\HomepageBanner;
use App\Modules\Cms\Services\CmsService;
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
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Phase 10 admin: CMS/blog/banners/coupons/referrals/memberships/support/analytics/deliveries. */
class AdminController extends Controller
{
    public function __construct(
        private readonly CmsService $cms,
        private readonly CouponEngine $coupons,
        private readonly ReferralService $referrals,
        private readonly SupportService $support,
        private readonly AnalyticsService $analytics,
        private readonly NotificationDeliveryService $notifications,
        private readonly AuditLogger $audit,
    ) {}

    private function ok(Request $request, mixed $data, string $redirect, ?string $message = null, int $status = 200)
    {
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['success' => true, 'data' => $data, 'message' => $message], $status);
        }
        return redirect()->to($redirect)->with('success', $message);
    }

    // ---- CMS pages ----
    public function pages(Request $request)
    {
        return Inertia::render('Admin/Phase10/Index', [
            'section' => 'pages',
            'pages' => CmsPage::query()->with('versions')->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn ($p) => CmsService::presentPage($p, admin: true))->all(),
        ]);
    }

    public function pageRules(?int $ignore = null): array
    {
        $rules = [
            'slug' => ['required', 'string', 'max:120', Rule::unique('cms_pages', 'slug')->ignore($ignore)],
            'page_type' => ['nullable', 'string', 'max:32'],
            'status' => ['nullable', 'in:draft,published,archived'],
            'canonical_url' => ['nullable', 'url', 'max:500'],
            'og_image' => ['nullable', 'string', 'max:500'],
            'robots' => ['nullable', 'string', 'max:64'],
            'faq_items' => ['nullable', 'array'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
        foreach (['en','ne','hi'] as $l) {
            $rules["title_$l"] = ['nullable', 'string', 'max:255'];
            $rules["body_$l"] = ['nullable', 'string'];
            $rules["meta_title_$l"] = ['nullable', 'string', 'max:255'];
            $rules["meta_description_$l"] = ['nullable', 'string', 'max:500'];
        }
        return $rules;
    }

    public function storePage(Request $request)
    {
        $data = $request->validate($this->pageRules());
        if (($data['status'] ?? 'draft') === 'published' && ! $request->user()->hasPermission('cms.publish')) abort(403);
        $page = $this->cms->savePage($request->user(), $data);
        return $this->ok($request, ['page' => CmsService::presentPage($page, admin: true)], '/admin/cms/pages', __('app.phase10.admin.saved'), 201);
    }

    public function updatePage(Request $request, CmsPage $page)
    {
        $data = $request->validate($this->pageRules($page->id));
        if (($data['status'] ?? $page->status) === 'published' && $page->status !== 'published'
            && ! $request->user()->hasPermission('cms.publish')) abort(403);
        $page = $this->cms->savePage($request->user(), $data, $page);
        return $this->ok($request, ['page' => CmsService::presentPage($page, admin: true)], '/admin/cms/pages', __('app.phase10.admin.saved'));
    }

    public function publishPage(Request $request, CmsPage $page)
    {
        $data = $request->validate(['legal_reviewed' => ['nullable', 'boolean']]);
        $page = $this->cms->publishPage($request->user(), $page, (bool) ($data['legal_reviewed'] ?? false));
        return $this->ok($request, ['page' => CmsService::presentPage($page, admin: true)], '/admin/cms/pages', __('app.phase10.admin.published'));
    }

    public function unpublishPage(Request $request, CmsPage $page)
    {
        $page = $this->cms->unpublishPage($request->user(), $page);
        return $this->ok($request, ['page' => CmsService::presentPage($page, admin: true)], '/admin/cms/pages', __('app.phase10.admin.saved'));
    }

    public function destroyPage(Request $request, CmsPage $page)
    {
        abort_if($page->is_system, 422);
        $this->audit->log('cms.page_deleted', $page, actor: $request->user());
        $page->delete();
        return $this->ok($request, null, '/admin/cms/pages', __('app.phase10.admin.deleted'));
    }

    // ---- Blog ----
    public function blog(Request $request)
    {
        return Inertia::render('Admin/Phase10/Index', [
            'section' => 'blog',
            'posts' => BlogPost::query()->with(['category','author','tags'])->latest('id')->limit(200)->get()
                ->map(fn ($p) => CmsService::presentPost($p, admin: true))->all(),
            'categories' => BlogCategory::query()->orderBy('sort_order')->get()
                ->map(fn ($c) => ['id' => $c->id, 'slug' => $c->slug, 'name_en' => $c->name_en, 'name_ne' => $c->name_ne, 'name_hi' => $c->name_hi, 'is_active' => (bool) $c->is_active])->all(),
            'can_publish' => $request->user()->hasPermission('blog.publish'),
        ]);
    }

    public function postRules(?int $ignore = null): array
    {
        $rules = [
            'slug' => ['required', 'string', 'max:180', Rule::unique('blog_posts', 'slug')->ignore($ignore)],
            'category_id' => ['nullable', 'integer', 'exists:blog_categories,id'],
            'author_id' => ['nullable', 'integer', 'exists:users,id'],
            'featured_image' => ['nullable', 'string', 'max:500'],
            'canonical_url' => ['nullable', 'url', 'max:500'],
            'robots' => ['nullable', 'string', 'max:64'],
            'scheduled_at' => ['nullable', 'date'],
            'tags' => ['nullable', 'array'], 'tags.*' => ['string', 'max:60'],
        ];
        foreach (['en','ne','hi'] as $l) {
            $rules["title_$l"] = ['nullable', 'string', 'max:255'];
            $rules["excerpt_$l"] = ['nullable', 'string', 'max:1000'];
            $rules["body_$l"] = ['nullable', 'string'];
            $rules["meta_title_$l"] = ['nullable', 'string', 'max:255'];
            $rules["meta_description_$l"] = ['nullable', 'string', 'max:500'];
        }
        return $rules;
    }

    public function storePost(Request $request)
    {
        $post = $this->cms->savePost($request->user(), $request->validate($this->postRules()));
        return $this->ok($request, ['post' => CmsService::presentPost($post, admin: true)], '/admin/blog', __('app.phase10.admin.saved'), 201);
    }

    public function updatePost(Request $request, BlogPost $post)
    {
        $post = $this->cms->savePost($request->user(), $request->validate($this->postRules($post->id)), $post);
        return $this->ok($request, ['post' => CmsService::presentPost($post, admin: true)], '/admin/blog', __('app.phase10.admin.saved'));
    }

    public function transitionPost(Request $request, BlogPost $post)
    {
        $data = $request->validate([
            'to' => ['required', 'in:draft,in_review,approved,published,scheduled,archived'],
            'note' => ['nullable', 'string', 'max:1000'],
            'scheduled_at' => ['nullable', 'date'],
        ]);
        try {
            $post = $this->cms->transitionPost($request->user(), $post, $data['to'], $data['note'] ?? null, $data['scheduled_at'] ?? null);
        } catch (\InvalidArgumentException $e) {
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['success' => false, 'error' => ['code' => 'invalid_transition', 'message' => $e->getMessage()]], 422);
            }
            return back()->withErrors(['phase10' => $e->getMessage()]);
        }
        return $this->ok($request, ['post' => CmsService::presentPost($post, admin: true)], '/admin/blog', __('app.phase10.admin.saved'));
    }

    public function destroyPost(Request $request, BlogPost $post)
    {
        $this->audit->log('cms.blog_deleted', $post, actor: $request->user());
        $post->delete();
        return $this->ok($request, null, '/admin/blog', __('app.phase10.admin.deleted'));
    }

    public function storeBlogCategory(Request $request)
    {
        $data = $request->validate([
            'slug' => ['required', 'string', 'max:120', 'unique:blog_categories,slug'],
            'name_en' => ['required', 'string', 'max:255'], 'name_ne' => ['nullable', 'string', 'max:255'],
            'name_hi' => ['nullable', 'string', 'max:255'], 'is_active' => ['nullable', 'boolean'],
        ]);
        $category = BlogCategory::create($data);
        $this->audit->log('cms.blog_category_saved', $category, actor: $request->user());
        return $this->ok($request, ['category' => $category], '/admin/blog', __('app.phase10.admin.saved'), 201);
    }

    // ---- Banners ----
    public function banners(Request $request)
    {
        return Inertia::render('Admin/Phase10/Index', [
            'section' => 'banners',
            'banners' => HomepageBanner::query()->orderBy('placement')->orderBy('sort_order')->get()
                ->map(fn ($b) => CmsService::presentBanner($b, admin: true))->all(),
        ]);
    }

    public function bannerRules(): array
    {
        $rules = [
            'placement' => ['required', 'in:announcement,hero,section'],
            'section_key' => ['nullable', 'string', 'max:64'],
            'cta_url' => ['nullable', 'string', 'max:500'],
            'image' => ['nullable', 'string', 'max:500'],
            'is_visible' => ['nullable', 'boolean'], 'sort_order' => ['nullable', 'integer', 'min:0'],
            'starts_at' => ['nullable', 'date'], 'ends_at' => ['nullable', 'date'],
        ];
        foreach (['en','ne','hi'] as $l) {
            $rules["title_$l"] = ['nullable', 'string', 'max:255'];
            $rules["body_$l"] = ['nullable', 'string', 'max:1000'];
            $rules["cta_label_$l"] = ['nullable', 'string', 'max:120'];
        }
        return $rules;
    }

    public function storeBanner(Request $request)
    {
        try {
            $banner = $this->cms->saveBanner($request->user(), $request->validate($this->bannerRules()));
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['cta_url' => $e->getMessage()]);
        }
        return $this->ok($request, ['banner' => CmsService::presentBanner($banner, admin: true)], '/admin/banners', __('app.phase10.admin.saved'), 201);
    }

    public function updateBanner(Request $request, HomepageBanner $banner)
    {
        try {
            $banner = $this->cms->saveBanner($request->user(), $request->validate($this->bannerRules()), $banner);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['cta_url' => $e->getMessage()]);
        }
        return $this->ok($request, ['banner' => CmsService::presentBanner($banner, admin: true)], '/admin/banners', __('app.phase10.admin.saved'));
    }

    public function destroyBanner(Request $request, HomepageBanner $banner)
    {
        $this->audit->log('cms.banner_deleted', $banner, actor: $request->user());
        $banner->delete();
        return $this->ok($request, null, '/admin/banners', __('app.phase10.admin.deleted'));
    }

    // ---- Coupons ----
    public function coupons(Request $request)
    {
        $coupons = Coupon::query()->withCount('redemptions')
            ->withSum(['redemptions as discount_total' => fn ($q) => $q->where('status', 'applied')], 'discount_paisa')
            ->latest('id')->get();
        return Inertia::render('Admin/Phase10/Index', [
            'section' => 'coupons',
            'coupons' => $coupons->map(fn ($c) => CouponEngine::present($c))->all(),
            'scopes' => CouponEngine::SCOPES,
        ]);
    }

    public function couponRules(?int $ignore = null): array
    {
        return [
            'code' => ['required', 'string', 'max:60', Rule::unique('coupons', 'code')->ignore($ignore)],
            'type' => ['required', 'in:fixed,percent'],
            'value_paisa' => ['nullable', 'integer', 'min:1', 'required_if:type,fixed'],
            'percent_bps' => ['nullable', 'integer', 'min:1', 'max:10000', 'required_if:type,percent'],
            'min_spend_paisa' => ['nullable', 'integer', 'min:0'],
            'max_discount_paisa' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'], 'expires_at' => ['nullable', 'date'],
            'usage_limit' => ['nullable', 'integer', 'min:1'], 'per_user_limit' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['nullable', 'boolean'], 'description' => ['nullable', 'string', 'max:255'],
            'scopes' => ['nullable', 'array'], 'scopes.*' => ['in:shop,puja,courses,consultation,ai,membership,all'],
            'first_time_only' => ['nullable', 'boolean'],
            'country_code' => ['nullable', 'string', 'size:2'], 'currency' => ['nullable', 'string', 'size:3'],
            'eligible_user_ids' => ['nullable', 'array'], 'eligible_user_ids.*' => ['integer'],
            'campaign' => ['nullable', 'string', 'max:120'],
        ];
    }

    public function storeCoupon(Request $request)
    {
        $coupon = $this->coupons->saveCoupon($request->user(), $request->validate($this->couponRules()));
        return $this->ok($request, ['coupon' => CouponEngine::present($coupon)], '/admin/marketing/coupons', __('app.phase10.admin.saved'), 201);
    }

    public function updateCoupon(Request $request, Coupon $coupon)
    {
        $coupon = $this->coupons->saveCoupon($request->user(), $request->validate($this->couponRules($coupon->id)), $coupon);
        return $this->ok($request, ['coupon' => CouponEngine::present($coupon)], '/admin/marketing/coupons', __('app.phase10.admin.saved'));
    }

    public function destroyCoupon(Request $request, Coupon $coupon)
    {
        if ($coupon->redemptions()->where('status', 'applied')->exists()) {
            $coupon->update(['is_active' => false]);
        } else {
            $coupon->delete();
        }
        $this->audit->log('marketing.coupon_deleted', $coupon, actor: $request->user());
        return $this->ok($request, null, '/admin/marketing/coupons', __('app.phase10.admin.deleted'));
    }

    // ---- Referrals ----
    public function referrals(Request $request)
    {
        $rows = Referral::query()->with(['referrer','referee'])->latest('id')->limit(200)->get();
        return Inertia::render('Admin/Phase10/Index', [
            'section' => 'referrals',
            'referrals' => $rows->map(fn ($r) => ReferralService::present($r))->all(),
            'stats' => [
                'total' => Referral::count(),
                'rewarded' => Referral::query()->where('status', 'rewarded')->count(),
                'flagged' => Referral::query()->where('status', 'flagged')->count(),
                'reward_paisa' => (int) Referral::query()->where('status', 'rewarded')->sum('referrer_reward_paisa')
                    + (int) Referral::query()->where('status', 'rewarded')->sum('referee_reward_paisa'),
            ],
        ]);
    }

    public function approveReferral(Request $request, Referral $referral)
    {
        $referral = $this->referrals->reward($referral, 'admin_approved', null, $request->user());
        return $this->ok($request, ['referral' => ReferralService::present($referral->load(['referrer','referee']))],
            '/admin/marketing/referrals', __('app.phase10.admin.saved'));
    }

    public function voidReferral(Request $request, Referral $referral)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $referral = $this->referrals->void($request->user(), $referral, $data['reason']);
        return $this->ok($request, ['referral' => ReferralService::present($referral)], '/admin/marketing/referrals', __('app.phase10.admin.saved'));
    }

    // ---- Memberships ----
    public function memberships(Request $request)
    {
        return Inertia::render('Admin/Phase10/Index', [
            'section' => 'memberships',
            'plans' => MembershipPlan::query()->orderBy('sort_order')->get()->map(fn ($p) => MembershipService::presentPlan($p))->all(),
            'members' => Membership::query()->with(['plan','user'])->latest('id')->limit(100)->get()
                ->map(fn ($m) => MembershipService::present($m))->all(),
        ]);
    }

    public function planRules(?int $ignore = null): array
    {
        $rules = [
            'slug' => ['required', 'string', 'max:64', Rule::unique('membership_plans', 'slug')->ignore($ignore)],
            'tier' => ['required', 'in:free,premium,vip'],
            'price_paisa' => ['required', 'integer', 'min:0'], 'currency' => ['nullable', 'string', 'size:3'],
            'duration_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'benefits' => ['nullable', 'array'],
            'benefits.ai_daily_allowance' => ['nullable', 'integer', 'min:0'],
            'benefits.ai_total_allowance' => ['nullable', 'integer', 'min:0'],
            'benefits.consultation_discount_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'benefits.course_discount_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'benefits.shop_discount_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'benefits.free_reports_per_month' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'], 'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
        foreach (['en','ne','hi'] as $l) {
            $rules["name_$l"] = ['nullable', 'string', 'max:255'];
            $rules["description_$l"] = ['nullable', 'string', 'max:1000'];
        }
        return $rules;
    }

    public function storePlan(Request $request)
    {
        $plan = MembershipPlan::create($request->validate($this->planRules()));
        $this->audit->log('marketing.membership_plan_saved', $plan, actor: $request->user());
        return $this->ok($request, ['plan' => MembershipService::presentPlan($plan)], '/admin/marketing/memberships', __('app.phase10.admin.saved'), 201);
    }

    public function updatePlan(Request $request, MembershipPlan $plan)
    {
        $plan->update($request->validate($this->planRules($plan->id)));
        $this->audit->log('marketing.membership_plan_saved', $plan, actor: $request->user());
        return $this->ok($request, ['plan' => MembershipService::presentPlan($plan->fresh())], '/admin/marketing/memberships', __('app.phase10.admin.saved'));
    }

    public function destroyPlan(Request $request, MembershipPlan $plan)
    {
        if ($plan->memberships()->exists()) $plan->update(['is_active' => false]);
        else $plan->delete();
        $this->audit->log('marketing.membership_plan_deleted', $plan, actor: $request->user());
        return $this->ok($request, null, '/admin/marketing/memberships', __('app.phase10.admin.deleted'));
    }

    // ---- Support admin ----
    public function supportIndex(Request $request)
    {
        $query = SupportTicket::query()->with(['category','user','assignee'])->latest('id');
        if ($request->filled('status')) $query->where('status', $request->string('status'));
        if ($request->filled('priority')) $query->where('priority', $request->string('priority'));
        $tickets = $query->paginate(30)->withQueryString();
        return Inertia::render('Admin/Phase10/Index', [
            'section' => 'support',
            'tickets' => collect($tickets->items())->map(fn ($t) => SupportService::present($t, staff: true, full: false))->all(),
            'categories' => SupportCategory::query()->orderBy('sort_order')->get()
                ->map(fn ($c) => ['id' => $c->id, 'slug' => $c->slug, 'name_en' => $c->name_en, 'sla_hours' => $c->sla_hours, 'is_active' => (bool) $c->is_active])->all(),
            'agents' => User::query()->whereHas('roles', fn ($q) => $q->whereIn('slug', ['admin','super_admin','support_agent']))
                ->orderBy('name')->limit(100)->get(['id','name','email'])->all(),
            'filters' => $request->only(['status','priority']),
        ]);
    }

    public function supportShow(Request $request, string $uuid)
    {
        $ticket = SupportTicket::query()->where('uuid', $uuid)
            ->with(['category','user','assignee','messages.attachments','messages.user'])->first();
        abort_unless($ticket, 404);
        return Inertia::render('Admin/Phase10/Index', [
            'section' => 'support_show',
            'ticket' => SupportService::present($ticket, staff: true),
            'agents' => User::query()->whereHas('roles', fn ($q) => $q->whereIn('slug', ['admin','super_admin','support_agent']))
                ->orderBy('name')->limit(100)->get(['id','name','email'])->all(),
        ]);
    }

    public function supportReply(Request $request, string $uuid)
    {
        $ticket = SupportTicket::query()->where('uuid', $uuid)->first();
        abort_unless($ticket, 404);
        $data = $request->validate([
            'message' => ['required', 'string', 'max:5000'],
            'is_internal' => ['nullable', 'boolean'],
            'attachments' => ['nullable', 'array', 'max:5'], 'attachments.*' => ['file', 'max:10240'],
        ]);
        $this->support->reply($request->user(), $ticket, $data['message'], (bool) ($data['is_internal'] ?? false),
            $request->file('attachments') ?? []);
        return $this->ok($request, ['ticket' => SupportService::present($ticket->fresh(['category','user','assignee','messages.attachments','messages.user']), staff: true)],
            '/admin/support/'.$ticket->uuid, __('app.phase10.support.replied'));
    }

    public function supportUpdate(Request $request, string $uuid)
    {
        $ticket = SupportTicket::query()->where('uuid', $uuid)->first();
        abort_unless($ticket, 404);
        $data = $request->validate([
            'status' => ['nullable', 'in:open,pending,in_progress,resolved,closed'],
            'priority' => ['nullable', 'in:low,normal,high,urgent'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'category_id' => ['nullable', 'integer', 'exists:support_categories,id'],
        ]);
        $ticket = $this->support->updateTicket($request->user(), $ticket, $data);
        return $this->ok($request, ['ticket' => SupportService::present($ticket, staff: true)],
            '/admin/support/'.$ticket->uuid, __('app.phase10.admin.saved'));
    }

    public function storeSupportCategory(Request $request)
    {
        $data = $request->validate([
            'slug' => ['required', 'string', 'max:64', 'unique:support_categories,slug'],
            'name_en' => ['required', 'string', 'max:255'], 'name_ne' => ['nullable', 'string', 'max:255'],
            'name_hi' => ['nullable', 'string', 'max:255'], 'sla_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $category = SupportCategory::create($data);
        $this->audit->log('support.category_saved', $category, actor: $request->user());
        return $this->ok($request, ['category' => $category], '/admin/support', __('app.phase10.admin.saved'), 201);
    }

    // ---- Analytics + deliveries ----
    public function analytics(Request $request)
    {
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        return Inertia::render('Admin/Phase10/Index', [
            'section' => 'analytics',
            'analytics' => $this->analytics->overview($data['from'] ?? null, $data['to'] ?? null),
        ]);
    }

    public function deliveries(Request $request)
    {
        $query = NotificationDelivery::query()->latest('id');
        if ($request->filled('status')) $query->where('status', $request->string('status'));
        if ($request->filled('channel')) $query->where('channel', $request->string('channel'));
        $rows = $query->paginate(50)->withQueryString();
        return Inertia::render('Admin/Phase10/Index', [
            'section' => 'deliveries',
            'deliveries' => collect($rows->items())->map(fn ($d) => NotificationDeliveryService::presentDelivery($d))->all(),
            'channel_status' => collect(NotificationDeliveryService::CHANNELS)
                ->mapWithKeys(fn ($c) => [$c => $this->notifications->channelConfigured($c)])->all(),
            'filters' => $request->only(['status','channel']),
        ]);
    }

    public function retryDelivery(Request $request, NotificationDelivery $delivery)
    {
        $delivery = $this->notifications->retry($delivery);
        return $this->ok($request, ['delivery' => NotificationDeliveryService::presentDelivery($delivery)],
            '/admin/notifications/deliveries', __('app.phase10.admin.saved'));
    }
}
