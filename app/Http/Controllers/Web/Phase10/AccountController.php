<?php
namespace App\Http\Controllers\Web\Phase10;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Services\PublicDataCache;
use App\Modules\Finance\Exceptions\InsufficientFundsException;
use App\Modules\Marketing\Exceptions\MarketingException;
use App\Modules\Marketing\Models\Membership;
use App\Modules\Marketing\Models\MembershipPlan;
use App\Modules\Marketing\Services\CouponEngine;
use App\Modules\Marketing\Services\MembershipService;
use App\Modules\Marketing\Services\ReferralService;
use App\Modules\Notifications\Services\NotificationDeliveryService;
use App\Modules\Support\Models\SupportCategory;
use App\Modules\Support\Models\SupportTicket;
use App\Modules\Support\Services\SupportService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

/** Authenticated Phase 10: membership purchase, referrals, support, notification prefs. */
class AccountController extends Controller
{
    public function __construct(
        private readonly MembershipService $memberships,
        private readonly ReferralService $referrals,
        private readonly SupportService $support,
        private readonly NotificationDeliveryService $notifications,
        private readonly CouponEngine $coupons,
    ) {}

    private function ok(Request $request, mixed $data, string $redirect, ?string $message = null, int $status = 200)
    {
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['success' => true, 'data' => $data, 'message' => $message], $status);
        }
        return redirect()->to($redirect)->with('success', $message);
    }

    private function fail(Request $request, \Throwable $e)
    {
        [$code, $message, $status] = match (true) {
            $e instanceof MarketingException => [$e->errorCode, $e->getMessage(), $e->status],
            $e instanceof InsufficientFundsException => ['insufficient_funds', __('app.phase10.membership.insufficient'), 422],
            default => throw $e,
        };
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['success' => false, 'error' => ['code' => $code, 'message' => $message]], $status);
        }
        return back()->withInput()->withErrors(['phase10' => $message]);
    }

    // Membership
    public function purchaseMembership(Request $request)
    {
        $data = $request->validate([
            'plan_slug' => ['required', 'string', 'max:64'],
            'idempotency_key' => ['nullable', 'string', 'max:120'],
            'coupon_code' => ['nullable', 'string', 'max:60'],
        ]);
        try {
            $plan = MembershipPlan::query()->where('slug', $data['plan_slug'])->where('is_active', true)->first();
            abort_unless($plan, 404);
            $membership = $this->memberships->purchase($request->user(), $plan,
                $data['idempotency_key'] ?? (string) Str::uuid(), $data['coupon_code'] ?? null);
        } catch (\Throwable $e) {
            return $this->fail($request, $e);
        }
        return $this->ok($request, ['membership' => MembershipService::present($membership)],
            '/membership', __('app.phase10.membership.purchased'), 201);
    }

    public function cancelMembership(Request $request, string $uuid)
    {
        $membership = Membership::query()->where('uuid', $uuid)->where('user_id', $request->user()->id)->first();
        abort_unless($membership, 404);
        $membership = $this->memberships->cancel($request->user(), $membership);
        return $this->ok($request, ['membership' => MembershipService::present($membership)],
            '/membership', __('app.phase10.membership.cancelled'));
    }

    // Coupons quote (any scope; server-side calc)
    public function couponQuote(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:60'],
            'scope' => ['required', 'in:'.implode(',', CouponEngine::SCOPES)],
            'gross_paisa' => ['required', 'integer', 'min:0'],
            'currency' => ['nullable', 'string', 'max:3'],
        ]);
        try {
            $quote = $this->coupons->quote($data['code'], $data['scope'], (int) $data['gross_paisa'],
                $request->user(), $data['currency'] ?? null);
        } catch (\Throwable $e) {
            return $this->fail($request, $e);
        }
        return response()->json(['success' => true, 'data' => [
            'code' => $quote['coupon']->code, 'discount_paisa' => $quote['discount_paisa'],
            'payable_paisa' => max(0, (int) $data['gross_paisa'] - $quote['discount_paisa']),
        ]]);
    }

    // Referrals
    public function referralsPage(Request $request)
    {
        return Inertia::render('Marketing/Referrals', [
            'referral' => $this->referrals->summary($request->user()),
        ]);
    }

    // Support
    public function supportIndex(Request $request)
    {
        $tickets = SupportTicket::query()->where('user_id', $request->user()->id)
            ->with('category')->latest('id')->paginate(20);
        return Inertia::render('Support/Index', [
            'tickets' => collect($tickets->items())->map(fn ($t) => SupportService::present($t, full: false))->all(),
            'categories' => PublicDataCache::supportCategories()
                ->map(fn ($c) => ['id' => $c->id, 'slug' => $c->slug, 'name' => $c->localized('name')])->all(),
        ]);
    }

    public function supportStore(Request $request)
    {
        $data = $request->validate([
            'category_id' => ['nullable', 'integer', 'exists:support_categories,id'],
            'subject' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
            'priority' => ['nullable', 'in:low,normal,high,urgent'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf,txt', 'max:10240'],
        ]);
        $ticket = $this->support->createTicket($request->user(), [...$data, 'source' => 'web'],
            $request->file('attachments') ?? []);
        return $this->ok($request, ['ticket' => SupportService::present($ticket)],
            '/support/'.$ticket->uuid, __('app.phase10.support.created'), 201);
    }

    public function supportShow(Request $request, string $uuid)
    {
        $ticket = SupportTicket::query()->where('uuid', $uuid)->where('user_id', $request->user()->id)
            ->with(['category','messages.attachments','messages.user'])->first();
        abort_unless($ticket, 404);
        return Inertia::render('Support/Show', ['ticket' => SupportService::present($ticket)]);
    }

    public function supportReply(Request $request, string $uuid)
    {
        $ticket = SupportTicket::query()->where('uuid', $uuid)->where('user_id', $request->user()->id)->first();
        abort_unless($ticket, 404);
        $data = $request->validate([
            'message' => ['required', 'string', 'max:5000'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf,txt', 'max:10240'],
        ]);
        $this->support->reply($request->user(), $ticket, $data['message'], false, $request->file('attachments') ?? []);
        return $this->ok($request, ['ticket' => SupportService::present($ticket->fresh(['category','messages.attachments','messages.user']))],
            '/support/'.$ticket->uuid, __('app.phase10.support.replied'));
    }

    public function supportRate(Request $request, string $uuid)
    {
        $ticket = SupportTicket::query()->where('uuid', $uuid)->where('user_id', $request->user()->id)->first();
        abort_unless($ticket, 404);
        $data = $request->validate(['rating' => ['required', 'integer', 'min:1', 'max:5'], 'comment' => ['nullable', 'string', 'max:1000']]);
        $this->support->rate($request->user(), $ticket, (int) $data['rating'], $data['comment'] ?? null);
        return $this->ok($request, ['ticket' => SupportService::present($ticket->fresh())],
            '/support/'.$ticket->uuid, __('app.phase10.support.rated'));
    }

    public function supportAttachment(Request $request, int $attachment)
    {
        $model = \App\Modules\Support\Models\SupportAttachment::query()->with('ticket','message')->find($attachment);
        abort_unless($model, 404);
        return $this->support->downloadAttachment($request->user(), $model);
    }

    // Notification preferences + push subscription + in-app list
    public function notificationPrefs(Request $request)
    {
        $user = $request->user();
        return Inertia::render('Support/NotificationPrefs', [
            'preferences' => $this->notifications->preferencesFor($user),
            'channels' => NotificationDeliveryService::CHANNELS,
            'categories' => NotificationDeliveryService::CATEGORIES,
            'vapid_public_key' => app(\App\Modules\Settings\Services\SettingsService::class)->get('notifications.push_vapid_public_key', ''),
            'notifications' => $user->notifications()->latest()->limit(30)->get()
                ->map(fn ($n) => ['id' => $n->id, 'data' => $n->data, 'read_at' => $n->read_at?->toIso8601String(),
                    'created_at' => $n->created_at?->toIso8601String()])->all(),
        ]);
    }

    public function updateNotificationPrefs(Request $request)
    {
        $data = $request->validate([
            'preferences' => ['required', 'array'],
            'preferences.*.channel' => ['required', 'in:'.implode(',', NotificationDeliveryService::CHANNELS)],
            'preferences.*.category' => ['required', 'in:'.implode(',', NotificationDeliveryService::CATEGORIES)],
            'preferences.*.enabled' => ['required', 'boolean'],
        ]);
        foreach ($data['preferences'] as $pref) {
            $this->notifications->setPreference($request->user(), $pref['channel'], $pref['category'], (bool) $pref['enabled']);
        }
        return $this->ok($request, ['preferences' => $this->notifications->preferencesFor($request->user())],
            '/notifications', __('app.phase10.notifications.prefs_saved'));
    }

    public function pushSubscribe(Request $request)
    {
        $data = $request->validate([
            'endpoint' => ['required', 'url', 'max:2000', 'starts_with:https://'],
            'keys' => ['required', 'array'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
        ]);
        $sub = $this->notifications->subscribePush($request->user(), $data['endpoint'], $data['keys'] ?? null, $request->userAgent());
        return response()->json(['success' => true, 'data' => ['id' => $sub->id]], 201);
    }

    public function pushUnsubscribe(Request $request)
    {
        $data = $request->validate(['endpoint' => ['required', 'url', 'max:2000']]);
        $removed = $this->notifications->unsubscribePush($request->user(), $data['endpoint']);
        return response()->json(['success' => true, 'data' => ['removed' => $removed]]);
    }

    public function markNotificationRead(Request $request, string $id)
    {
        $notification = $request->user()->notifications()->where('id', $id)->first();
        abort_unless($notification, 404);
        $notification->markAsRead();
        return $this->ok($request, null, '/notifications');
    }
}
