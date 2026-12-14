<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Phase 6 admin reports summary (read-only aggregation).
 *
 * AI / Live / Gifts tables are built by parallel workers, so every
 * section is guarded with Schema::hasTable()/hasColumn() and reports
 * `available: false` until that module merges. Column names are
 * probed from candidate lists so minor naming differences in the
 * sibling modules do not break the report; the coordinator should
 * confirm the final column names at integration time.
 *
 * Access: any of ai.admin.view / live.admin.view / stories.admin.view
 * (checked here; route should NOT use a single permission: middleware).
 */
class Phase6ReportsController extends Controller
{
    public const PERMISSIONS = ['ai.admin.view', 'live.admin.view', 'stories.admin.view'];

    public function index(Request $request): Response|JsonResponse
    {
        abort_unless($request->user()->hasAnyPermission(self::PERMISSIONS), 403);

        $days = (int) $request->query('days', 30);
        $days = in_array($days, [7, 30, 90], true) ? $days : 30;
        $since = now()->subDays($days);

        $report = [
            'days' => $days,
            'since' => $since->toIso8601String(),
            'ai' => $this->aiReport($since),
            'live' => $this->liveReport($since),
            'gifts' => $this->giftReport($since),
            'stories' => $this->storyReport($since),
        ];

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'data' => ['report' => $report]]);
        }

        return Inertia::render('Admin/Reports/Phase6', ['report' => $report]);
    }

    /** @return array<string, mixed> */
    private function aiReport(\DateTimeInterface $since): array
    {
        $hasUsage = Schema::hasTable('ai_usage_logs');
        $hasMessages = Schema::hasTable('ai_messages');
        if (! $hasUsage && ! $hasMessages) {
            return ['available' => false];
        }

        $report = ['available' => true, 'messages' => 0, 'tokens' => 0,
            'cost_paisa' => 0, 'revenue_paisa' => 0, 'failures' => 0, 'requests' => 0];

        if ($hasMessages) {
            $report['messages'] = $this->countSince('ai_messages', $since);
        }

        if ($hasUsage) {
            $report['requests'] = $this->countSince('ai_usage_logs', $since);
            $report['tokens'] = $this->sumFirstColumn('ai_usage_logs',
                ['total_tokens', 'tokens_total', 'tokens'], $since)
                ?: ($this->sumFirstColumn('ai_usage_logs', ['input_tokens', 'prompt_tokens'], $since)
                    + $this->sumFirstColumn('ai_usage_logs', ['output_tokens', 'completion_tokens'], $since));
            $report['cost_paisa'] = $this->sumFirstColumn('ai_usage_logs',
                ['estimated_cost_paisa', 'cost_paisa', 'provider_cost_paisa', 'cost'], $since);
            $report['revenue_paisa'] = $this->sumFirstColumn('ai_usage_logs',
                ['revenue_paisa', 'charged_paisa', 'price_paisa', 'amount_paisa'], $since);
            if (Schema::hasColumn('ai_usage_logs', 'status')) {
                $report['failures'] = (int) DB::table('ai_usage_logs')
                    ->whereIn('status', ['failed', 'failure', 'error'])
                    ->when(Schema::hasColumn('ai_usage_logs', 'created_at'),
                        fn ($q) => $q->where('created_at', '>=', $since))
                    ->count();
            }
        }

        return $report;
    }

    /** @return array<string, mixed> */
    private function liveReport(\DateTimeInterface $since): array
    {
        if (! Schema::hasTable('live_sessions')) {
            return ['available' => false];
        }

        $liveNow = 0;
        if (Schema::hasColumn('live_sessions', 'status')) {
            $liveNow = (int) DB::table('live_sessions')
                ->whereIn('status', ['live', 'ongoing', 'active', 'started'])
                ->count();
        }

        return [
            'available' => true,
            'sessions' => $this->countSince('live_sessions', $since),
            'live_now' => $liveNow,
            'viewers' => $this->sumFirstColumn('live_sessions',
                ['total_viewers', 'viewer_count', 'peak_viewers', 'current_viewers', 'viewers'], $since),
        ];
    }

    /** @return array<string, mixed> */
    private function giftReport(\DateTimeInterface $since): array
    {
        if (! Schema::hasTable('gift_transactions')) {
            return ['available' => false];
        }

        $query = DB::table('gift_transactions');
        if (Schema::hasColumn('gift_transactions', 'status')) {
            $query->whereNotIn('status', ['pending', 'failed', 'failure', 'refunded', 'cancelled', 'canceled']);
        }
        if (Schema::hasColumn('gift_transactions', 'created_at')) {
            $query->where('created_at', '>=', $since);
        }

        return [
            'available' => true,
            'count' => (int) (clone $query)->count(),
            'revenue_paisa' => $this->sumFirstColumn('gift_transactions',
                ['price_snapshot_paisa', 'amount_paisa', 'gross_paisa', 'total_paisa', 'price_paisa'], $since, excludeFailed: true),
            'commission_paisa' => $this->sumFirstColumn('gift_transactions',
                ['commission_paisa', 'platform_commission_paisa', 'platform_fee_paisa'], $since, excludeFailed: true),
        ];
    }

    /** @return array<string, mixed> */
    private function storyReport(\DateTimeInterface $since): array
    {
        if (! Schema::hasTable('stories')) {
            return ['available' => false];
        }

        $byStatus = DB::table('stories')->where('created_at', '>=', $since)
            ->selectRaw('status, COUNT(*) as c')->groupBy('status')
            ->pluck('c', 'status')->map(fn ($c) => (int) $c)->all();

        return [
            'available' => true,
            'total' => array_sum($byStatus),
            'by_status' => array_merge(
                ['pending' => 0, 'approved' => 0, 'rejected' => 0, 'removed' => 0],
                $byStatus,
            ),
            'views' => Schema::hasTable('story_views') ? $this->countSince('story_views', $since) : 0,
            'reactions' => Schema::hasTable('story_reactions') ? $this->countSince('story_reactions', $since) : 0,
        ];
    }

    private function countSince(string $table, \DateTimeInterface $since): int
    {
        $query = DB::table($table);
        if (Schema::hasColumn($table, 'created_at')) {
            $query->where('created_at', '>=', $since);
        }

        return (int) $query->count();
    }

    /**
     * Sum the first existing candidate column (0 when none exists).
     *
     * @param  list<string>  $candidates
     */
    private function sumFirstColumn(string $table, array $candidates, \DateTimeInterface $since, bool $excludeFailed = false): int
    {
        foreach ($candidates as $column) {
            if (! Schema::hasColumn($table, $column)) {
                continue;
            }
            $query = DB::table($table);
            if (Schema::hasColumn($table, 'created_at')) {
                $query->where('created_at', '>=', $since);
            }
            if ($excludeFailed && Schema::hasColumn($table, 'status')) {
                $query->whereNotIn('status', ['pending', 'failed', 'failure', 'refunded', 'cancelled', 'canceled']);
            }

            return (int) $query->sum($column);
        }

        return 0;
    }
}
