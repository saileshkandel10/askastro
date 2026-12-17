<?php
namespace App\Modules\Analytics\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Admin analytics from real DB queries only (no fabricated metrics).
 * Revenue by module = gross captured amounts per module table in range;
 * refunds summed from module refund columns/tables.
 */
class AnalyticsService
{
    public function overview(?string $from = null, ?string $to = null): array
    {
        $from = $from ? Carbon::parse($from)->startOfDay() : now()->subDays(29)->startOfDay();
        $to = $to ? Carbon::parse($to)->endOfDay() : now()->endOfDay();
        $range = [$from, $to];
        $sum = function (string $table, string $col, ?callable $filter = null, string $dateCol = 'created_at') use ($range): int {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $col)) return 0;
            $q = DB::table($table)->whereBetween($dateCol, $range);
            if ($filter) $filter($q);
            return (int) $q->sum($col);
        };
        $count = function (string $table, ?callable $filter = null, string $dateCol = 'created_at') use ($range): int {
            if (! Schema::hasTable($table)) return 0;
            $q = DB::table($table)->whereBetween($dateCol, $range);
            if ($filter) $filter($q);
            return (int) $q->count();
        };

        $registrations = $count('users');
        $activated = Schema::hasColumn('users', 'email_verified_at')
            ? $count('users', fn ($q) => $q->whereNotNull('email_verified_at')) : 0;
        // Conversion: registered in range who made any paid activity ever.
        $converted = 0;
        if (Schema::hasTable('users')) {
            $ids = DB::table('users')->whereBetween('created_at', $range)->pluck('id');
            if ($ids->isNotEmpty()) {
                $paidIds = collect();
                foreach ([['shop_orders','customer_id'],['course_enrollments','user_id'],['puja_bookings','customer_id'],['memberships','user_id']] as [$t,$c]) {
                    if (Schema::hasTable($t)) $paidIds = $paidIds->merge(DB::table($t)->whereIn($c, $ids)->pluck($c));
                }
                $converted = $paidIds->unique()->count();
            }
        }

        $revenue = [
            'consultation' => $sum('astrologer_earnings', 'gross_paisa', fn ($q) => $q->where(fn ($w) => $w->whereIn('service', ['consultation','chat','audio','video'])->orWhereNull('service'))),
            'puja' => $sum('puja_bookings', 'total_paisa', fn ($q) => $q->whereNotNull('paid_at'), 'paid_at'),
            'shop' => $sum('shop_orders', 'total_paisa', fn ($q) => $q->whereIn('payment_status', ['paid','cod_collected','partially_refunded'])),
            'courses' => $sum('course_enrollments', 'price_paisa', fn ($q) => $q->whereIn('status', ['active','completed'])),
            'ai' => $sum('ai_messages', 'charged_paisa', fn ($q) => $q->where('role', 'user')->where('status', 'completed'))
                + $sum('ai_subscriptions', 'price_snapshot_paisa'),
            'gifts' => $sum('gift_transactions', 'price_snapshot_paisa', fn ($q) => $q->where('status', 'completed')),
            'membership' => $sum('memberships', 'price_snapshot_paisa'),
        ];
        $refunds = [
            'shop' => $sum('shop_orders', 'refunded_paisa'),
            'courses' => $sum('course_refunds', 'amount_paisa'),
            'puja' => $sum('puja_bookings', 'refund_paisa'),
            'payments' => $sum('payment_refunds', 'amount_paisa'),
        ];

        // Retention cohorts: registration month -> % with paid activity in a later month (simple).
        $cohorts = [];
        if (Schema::hasTable('users')) {
            $months = DB::table('users')->whereBetween('created_at', $range)
                ->selectRaw($this->monthExpr('created_at').' as m, COUNT(*) as c')->groupBy('m')->orderBy('m')->get();
            foreach ($months as $row) {
                $ids = DB::table('users')->whereRaw($this->monthExpr('created_at').' = ?', [$row->m])->pluck('id');
                $retained = 0;
                if ($ids->isNotEmpty() && Schema::hasTable('wallet_transactions')) {
                    $retained = DB::table('wallets')->join('wallet_transactions', 'wallet_transactions.wallet_id', '=', 'wallets.id')
                        ->whereIn('wallets.user_id', $ids)
                        ->whereRaw($this->monthExpr('wallet_transactions.created_at').' > ?', [$row->m])
                        ->distinct()->count('wallets.user_id');
                }
                $cohorts[] = ['month' => $row->m, 'users' => (int) $row->c, 'retained' => $retained,
                    'retention_percent' => $row->c > 0 ? round($retained / $row->c * 100, 1) : 0];
            }
        }

        $membershipActive = Schema::hasTable('memberships')
            ? DB::table('memberships')->whereIn('status', ['active','cancelled'])->where('ends_at', '>', now())->count() : 0;
        $membershipExpired = $count('memberships', fn ($q) => $q->where('status', 'expired'), 'ends_at');
        $membershipCancelled = $count('memberships', fn ($q) => $q->whereNotNull('cancelled_at'), 'cancelled_at');

        $coupons = [];
        if (Schema::hasTable('coupon_redemptions')) {
            $coupons = DB::table('coupon_redemptions')->whereBetween('created_at', $range)->where('status', 'applied')
                ->selectRaw('coupon_code, scope, COUNT(*) as redemptions, SUM(discount_paisa) as discount_paisa, SUM(gross_paisa) as gross_paisa')
                ->groupBy('coupon_code', 'scope')->orderByDesc('redemptions')->limit(50)->get()
                ->map(fn ($r) => ['code' => $r->coupon_code, 'scope' => $r->scope, 'redemptions' => (int) $r->redemptions,
                    'discount_paisa' => (int) $r->discount_paisa, 'gross_paisa' => (int) $r->gross_paisa])->all();
        }
        $campaigns = [];
        if (Schema::hasTable('coupons') && Schema::hasColumn('coupons', 'campaign')) {
            $campaigns = DB::table('coupon_redemptions')->join('coupons', 'coupons.id', '=', 'coupon_redemptions.coupon_id')
                ->whereBetween('coupon_redemptions.created_at', $range)->where('coupon_redemptions.status', 'applied')
                ->whereNotNull('coupons.campaign')
                ->selectRaw('coupons.campaign as campaign, COUNT(*) as redemptions, SUM(coupon_redemptions.discount_paisa) as discount_paisa')
                ->groupBy('coupons.campaign')->get()
                ->map(fn ($r) => ['campaign' => $r->campaign, 'redemptions' => (int) $r->redemptions, 'discount_paisa' => (int) $r->discount_paisa])->all();
        }
        $referrals = Schema::hasTable('referrals') ? [
            'total' => $count('referrals'),
            'rewarded' => $count('referrals', fn ($q) => $q->where('status', 'rewarded')),
            'flagged' => $count('referrals', fn ($q) => $q->where('status', 'flagged')),
            'reward_paisa' => $sum('referrals', 'referrer_reward_paisa', fn ($q) => $q->where('status', 'rewarded'))
                + $sum('referrals', 'referee_reward_paisa', fn ($q) => $q->where('status', 'rewarded')),
        ] : [];

        $daily = [];
        if (Schema::hasTable('users')) {
            $daily = DB::table('users')->whereBetween('created_at', $range)
                ->selectRaw($this->dayExpr('created_at').' as d, COUNT(*) as c')->groupBy('d')->orderBy('d')->get()
                ->map(fn ($r) => ['date' => $r->d, 'registrations' => (int) $r->c])->all();
        }

        return [
            'from' => $from->toDateString(), 'to' => $to->toDateString(),
            'registrations' => $registrations, 'activated' => $activated,
            'activation_percent' => $registrations > 0 ? round($activated / $registrations * 100, 1) : 0,
            'converted' => $converted,
            'conversion_percent' => $registrations > 0 ? round($converted / $registrations * 100, 1) : 0,
            'revenue_by_module_paisa' => $revenue, 'revenue_total_paisa' => array_sum($revenue),
            'refunds_paisa' => $refunds, 'refunds_total_paisa' => array_sum($refunds),
            'retention_cohorts' => $cohorts,
            'membership' => ['active' => $membershipActive, 'expired_in_range' => $membershipExpired,
                'cancelled_in_range' => $membershipCancelled,
                'churn_percent' => ($membershipActive + $membershipExpired) > 0
                    ? round($membershipExpired / ($membershipActive + $membershipExpired) * 100, 1) : 0],
            'coupons' => $coupons, 'campaigns' => $campaigns, 'referrals' => $referrals,
            'support' => Schema::hasTable('support_tickets') ? [
                'created' => $count('support_tickets'),
                'resolved' => $count('support_tickets', fn ($q) => $q->whereIn('status', ['resolved','closed'])),
                'avg_satisfaction' => round((float) (DB::table('support_tickets')->whereNotNull('satisfaction_rating')->avg('satisfaction_rating') ?? 0), 2),
            ] : [],
            'daily_registrations' => $daily,
        ];
    }

    private function monthExpr(string $col): string
    {
        return DB::connection()->getDriverName() === 'mysql'
            ? "DATE_FORMAT($col, '%Y-%m')" : "strftime('%Y-%m', $col)";
    }
    private function dayExpr(string $col): string
    {
        return DB::connection()->getDriverName() === 'mysql'
            ? "DATE_FORMAT($col, '%Y-%m-%d')" : "strftime('%Y-%m-%d', $col)";
    }
}
