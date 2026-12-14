<?php

namespace App\Modules\Ai\Services;

use App\Models\User;
use App\Modules\Ai\Models\AiMessage;
use App\Modules\Ai\Models\AiSubscription;
use App\Modules\Ai\Models\AiSubscriptionPlan;
use App\Modules\Ai\Models\AiUsageLog;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Settings\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Shared admin logic for web + API parity: settings update (API key
 * write-only, encrypted, audit-redacted by SettingsService), plan CRUD
 * and usage analytics. Every mutation is audit-logged.
 */
class AiAdminService
{
    public function __construct(
        private readonly AiSettings $aiSettings,
        private readonly SettingsService $settings,
        private readonly AuditLogger $audit,
    ) {}

    /** @return array<string, mixed> validation rules for the settings form */
    public static function settingsRules(): array
    {
        return [
            'enabled' => ['boolean'],
            'provider' => ['required', Rule::in(['openai_compatible'])],
            'base_url' => ['required', 'url', 'max:255'],
            'api_key' => ['nullable', 'string', 'max:500'],
            'model' => ['required', 'string', 'max:128'],
            'system_prompt' => ['nullable', 'string', 'max:8000'],
            'prompt_en' => ['nullable', 'string', 'max:1000'],
            'prompt_ne' => ['nullable', 'string', 'max:1000'],
            'prompt_hi' => ['nullable', 'string', 'max:1000'],
            'temperature' => ['required', 'numeric', 'min:0', 'max:2'],
            'max_tokens' => ['required', 'integer', 'min:1', 'max:32000'],
            'max_message_chars' => ['required', 'integer', 'min:1', 'max:20000'],
            'daily_cap' => ['required', 'integer', 'min:0', 'max:10000'],
            'price_per_message_paisa' => ['required', 'integer', 'min:0'],
            'free_daily_allowance' => ['required', 'integer', 'min:0', 'max:10000'],
            'subscription_enabled' => ['boolean'],
            'cost_per_1k_tokens_paisa' => ['required', 'integer', 'min:0'],
        ];
    }

    /** @param array<string, mixed> $data validated settingsRules() data */
    public function updateSettings(array $data, User $actor, ?Request $request = null): array
    {
        $map = [
            'ai.enabled' => (bool) ($data['enabled'] ?? false),
            'ai.provider' => $data['provider'],
            'ai.base_url' => rtrim($data['base_url'], '/'),
            'ai.model' => $data['model'],
            'ai.system_prompt' => $data['system_prompt'] ?? '',
            'ai.prompt_en' => $data['prompt_en'] ?? '',
            'ai.prompt_ne' => $data['prompt_ne'] ?? '',
            'ai.prompt_hi' => $data['prompt_hi'] ?? '',
            'ai.temperature' => (float) $data['temperature'],
            'ai.max_tokens' => (int) $data['max_tokens'],
            'ai.max_message_chars' => (int) $data['max_message_chars'],
            'ai.daily_cap' => (int) $data['daily_cap'],
            'ai.price_per_message_paisa' => (int) $data['price_per_message_paisa'],
            'ai.free_daily_allowance' => (int) $data['free_daily_allowance'],
            'ai.subscription_enabled' => (bool) ($data['subscription_enabled'] ?? false),
            'ai.cost_per_1k_tokens_paisa' => (int) $data['cost_per_1k_tokens_paisa'],
        ];
        foreach ($map as $key => $value) {
            $this->settings->set($key, $value, $actor, $request, 'ai');
        }
        // Blank key = unchanged; a supplied key is stored encrypted and
        // audit-logged redacted by SettingsService.
        if (! empty($data['api_key'])) {
            $this->settings->set('ai.api_key', $data['api_key'], $actor, $request, 'ai', false, true);
        }

        $this->audit->log(
            action: 'ai.settings.updated',
            changes: ['keys' => array_keys($map), 'api_key_changed' => ! empty($data['api_key'])],
            actor: $actor,
            request: $request,
        );

        return $this->aiSettings->adminArray();
    }

    /** @return array<string, mixed> */
    public static function planRules(?AiSubscriptionPlan $plan = null): array
    {
        return [
            'name' => ['required', 'string', 'max:128'],
            'slug' => ['required', 'string', 'max:64', 'alpha_dash',
                Rule::unique('ai_subscription_plans', 'slug')->ignore($plan?->id)],
            'description' => ['nullable', 'string', 'max:1000'],
            'price_paisa' => ['required', 'integer', 'min:0'],
            'duration_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'daily_allowance' => ['nullable', 'integer', 'min:1'],
            'total_allowance' => ['nullable', 'integer', 'min:1'],
            'premium' => ['boolean'],
            'active' => ['boolean'],
            'sort' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /** @param array<string, mixed> $data */
    public function createPlan(array $data, User $actor, ?Request $request = null): AiSubscriptionPlan
    {
        $plan = AiSubscriptionPlan::create($this->planAttributes($data));
        $this->audit->log(action: 'ai.plan.created', subject: $plan, changes: $plan->toPublicArray(), actor: $actor, request: $request);

        return $plan;
    }

    /** @param array<string, mixed> $data */
    public function updatePlan(AiSubscriptionPlan $plan, array $data, User $actor, ?Request $request = null): AiSubscriptionPlan
    {
        $plan->update($this->planAttributes($data));
        $this->audit->log(action: 'ai.plan.updated', subject: $plan, changes: $plan->fresh()->toPublicArray(), actor: $actor, request: $request);

        return $plan->fresh();
    }

    public function deletePlan(AiSubscriptionPlan $plan, User $actor, ?Request $request = null): void
    {
        // Plans with subscriptions are deactivated instead of deleted so
        // purchase history/snapshots stay intact.
        if ($plan->subscriptions()->exists()) {
            $plan->update(['active' => false]);
            $this->audit->log(action: 'ai.plan.deactivated', subject: $plan, changes: $plan->toPublicArray(), actor: $actor, request: $request);

            return;
        }
        $this->audit->log(action: 'ai.plan.deleted', subject: $plan, changes: $plan->toPublicArray(), actor: $actor, request: $request);
        $plan->delete();
    }

    /** @param array<string, mixed> $data */
    private function planAttributes(array $data): array
    {
        return [
            'name' => $data['name'],
            'slug' => $data['slug'],
            'description' => $data['description'] ?? null,
            'price_paisa' => (int) $data['price_paisa'],
            'currency' => 'NPR',
            'duration_days' => (int) $data['duration_days'],
            'daily_allowance' => $data['daily_allowance'] ?? null,
            'total_allowance' => $data['total_allowance'] ?? null,
            'premium' => (bool) ($data['premium'] ?? false),
            'active' => (bool) ($data['active'] ?? true),
            'sort' => (int) ($data['sort'] ?? 0),
        ];
    }

    /** @return array<string, mixed> usage analytics for admin UI/API */
    public function analytics(): array
    {
        $now = CarbonImmutable::now('Asia/Kathmandu');
        $windows = [
            'today' => $now->startOfDay()->setTimezone(date_default_timezone_get()),
            'last_7d' => $now->subDays(6)->startOfDay()->setTimezone(date_default_timezone_get()),
            'last_30d' => $now->subDays(29)->startOfDay()->setTimezone(date_default_timezone_get()),
        ];

        $summary = [];
        foreach ($windows as $key => $since) {
            $logs = AiUsageLog::query()->where('created_at', '>=', $since);
            $summary[$key] = [
                'messages' => (clone $logs)->where('status', 'success')->count(),
                'failures' => (clone $logs)->where('status', 'failed')->count(),
                'unconfigured' => (clone $logs)->where('status', 'unconfigured')->count(),
                'total_tokens' => (int) (clone $logs)->where('status', 'success')->sum('total_tokens'),
                'estimated_cost_paisa' => (int) (clone $logs)->where('status', 'success')->sum('estimated_cost_paisa'),
                'revenue_charged_paisa' => (int) (clone $logs)->where('status', 'success')->sum('charged_paisa'),
            ];
        }

        $byDay = [];
        for ($i = 13; $i >= 0; $i--) {
            $day = $now->subDays($i)->startOfDay();
            $logs = AiUsageLog::query()
                ->whereBetween('created_at', [$day->setTimezone(date_default_timezone_get()), $day->addDay()->setTimezone(date_default_timezone_get())]);
            $byDay[] = [
                'date' => $day->format('Y-m-d'),
                'messages' => (clone $logs)->where('status', 'success')->count(),
                'failures' => (clone $logs)->where('status', 'failed')->count(),
                'total_tokens' => (int) (clone $logs)->where('status', 'success')->sum('total_tokens'),
                'revenue_charged_paisa' => (int) (clone $logs)->where('status', 'success')->sum('charged_paisa'),
            ];
        }

        $topUsers = AiUsageLog::query()
            ->where('status', 'success')->whereNotNull('user_id')
            ->where('created_at', '>=', $windows['last_30d'])
            ->selectRaw('user_id, COUNT(*) as messages, SUM(total_tokens) as total_tokens, SUM(charged_paisa) as charged_paisa')
            ->groupBy('user_id')->orderByDesc('messages')->limit(10)->get()
            ->map(fn ($row) => [
                'user_id' => (int) $row->user_id,
                'user_name' => User::query()->whereKey($row->user_id)->value('name'),
                'messages' => (int) $row->messages,
                'total_tokens' => (int) $row->total_tokens,
                'charged_paisa' => (int) $row->charged_paisa,
            ])->all();

        return [
            'summary' => $summary,
            'by_day' => $byDay,
            'top_users' => $topUsers,
            'active_subscriptions' => AiSubscription::query()
                ->where('status', 'active')->where('starts_at', '<=', now())
                ->where('ends_at', '>', now())->count(),
            'total_conversations' => \App\Modules\Ai\Models\AiConversation::count(),
            'total_messages' => AiMessage::query()->where('role', 'assistant')->where('status', 'completed')->count(),
            'recent_failures' => AiUsageLog::query()
                ->whereIn('status', ['failed', 'unconfigured'])->latest()->limit(20)->get()
                ->map(fn (AiUsageLog $log) => [
                    'id' => $log->id,
                    'provider' => $log->provider,
                    'model' => $log->model,
                    'status' => $log->status,
                    'error' => $log->error,
                    'created_at' => $log->created_at?->toIso8601String(),
                ])->all(),
        ];
    }
}
