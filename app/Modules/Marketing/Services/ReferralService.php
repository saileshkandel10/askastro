<?php
namespace App\Modules\Marketing\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Finance\Services\WalletService;
use App\Modules\Marketing\Exceptions\MarketingException;
use App\Modules\Marketing\Models\Referral;
use App\Modules\Marketing\Models\ReferralCode;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Referrals: per-user code/link, attribution at registration (code entry
 * or cookie), reward on qualifying event (settings: first_paid|recharge,
 * minimum paisa), promo credits via Finance grantPromo (5000 -> 2020).
 * Abuse: self-referral rejected; same IP/device as referrer's recent
 * signup/login flags the referral for admin approval instead of auto-pay;
 * per-referrer reward cap from settings.
 */
class ReferralService
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly WalletService $wallets,
        private readonly AuditLogger $audit,
    ) {}

    public function enabled(): bool { return (bool) $this->settings->get('referrals.enabled', true); }

    public function codeFor(User $user): ReferralCode
    {
        return ReferralCode::query()->firstOrCreate(['user_id' => $user->id], [
            'code' => $this->uniqueCode($user), 'is_active' => true,
        ]);
    }

    private function uniqueCode(User $user): string
    {
        do { $code = 'AA'.Str::upper(Str::random(8)); }
        while (ReferralCode::query()->where('code', $code)->exists());
        return $code;
    }

    public function linkFor(User $user): string
    {
        return url('/register?ref='.$this->codeFor($user)->code);
    }

    /** Attribute a newly registered user. Returns referral or null (invalid/self/disabled silently ignored at signup, except self is recorded as void for audit when code is own). */
    public function attribute(User $referee, ?string $code, ?Request $request = null): ?Referral
    {
        if (! $this->enabled() || ! $code) return null;
        $code = Str::upper(trim($code));
        $owner = ReferralCode::query()->where('code', $code)->where('is_active', true)->first();
        if (! $owner) return null;
        if (Referral::query()->where('referee_id', $referee->id)->exists()) return null;
        $flags = [];
        $status = 'pending';
        if ($owner->user_id === $referee->id) { $flags[] = 'self_referral'; $status = 'void'; }
        $ip = $request?->ip();
        $deviceHash = $request ? hash('sha256', (string) $request->userAgent()) : null;
        // Same IP/device as referrer's known devices => flag for review.
        if ($status === 'pending' && $ip) {
            $sameIp = DB::table('user_devices')->where('user_id', $owner->user_id)->where('ip_address', $ip)->exists()
                || Referral::query()->where('referrer_id', $owner->user_id)->where('signup_ip', $ip)->where('referee_id', '!=', $referee->id)->exists();
            if ($sameIp) { $flags[] = 'same_ip'; $status = 'flagged'; }
        }
        if ($status === 'pending' && $deviceHash) {
            $sameDevice = Referral::query()->where('referrer_id', $owner->user_id)->where('device_hash', $deviceHash)->exists();
            if ($sameDevice && (bool) $this->settings->get('referrals.flag_same_device', false)) { $flags[] = 'same_device'; $status = 'flagged'; }
        }
        $referral = Referral::create([
            'referrer_id' => $owner->user_id, 'referee_id' => $referee->id, 'code' => $code,
            'status' => $status, 'flags' => $flags ?: null, 'signup_ip' => $ip, 'device_hash' => $deviceHash,
            'void_reason' => $status === 'void' ? 'self_referral' : null,
        ]);
        $this->audit->log('marketing.referral_attributed', $referral, context: ['flags' => $flags]);
        return $referral;
    }

    /**
     * Called from paid flows. $event: recharge|first_paid. Rewards only
     * when settings qualifying event matches (or 'any'), amount meets the
     * minimum, referral is pending (flagged needs admin approval), and
     * the referrer is under the reward cap.
     */
    public function qualify(User $referee, string $event, int $amountPaisa, ?string $reference = null): ?Referral
    {
        if (! $this->enabled()) return null;
        $configured = (string) $this->settings->get('referrals.qualifying_event', 'first_paid');
        if ($configured !== 'any' && $configured !== $event) return null;
        if ($amountPaisa < (int) $this->settings->get('referrals.min_qualifying_paisa', 10000)) return null;
        $referral = Referral::query()->where('referee_id', $referee->id)->where('status', 'pending')->first();
        if (! $referral) return null;
        return $this->reward($referral, $event, $reference);
    }

    public function reward(Referral $referral, string $event = 'manual', ?string $reference = null, ?User $actor = null): Referral
    {
        return DB::transaction(function () use ($referral, $event, $reference, $actor) {
            $locked = Referral::query()->whereKey($referral->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'rewarded') return $locked;
            if (! in_array($locked->status, ['pending', 'flagged', 'qualified'], true)) {
                throw new MarketingException('referral_not_rewardable', __('app.phase10.referral.not_rewardable'));
            }
            $cap = (int) $this->settings->get('referrals.max_rewards_per_referrer', 0);
            if ($cap > 0 && Referral::query()->where('referrer_id', $locked->referrer_id)->where('status', 'rewarded')->count() >= $cap) {
                $locked->update(['status' => 'flagged', 'flags' => array_values(array_unique([...($locked->flags ?? []), 'cap_reached']))]);
                return $locked;
            }
            $referrerReward = (int) $this->settings->get('referrals.referrer_reward_paisa', 10000);
            $refereeReward = (int) $this->settings->get('referrals.referee_reward_paisa', 5000);
            $locked->update([
                'status' => 'qualified', 'qualifying_event' => $event, 'qualifying_reference' => $reference,
                'qualified_at' => now(), 'referrer_reward_paisa' => $referrerReward, 'referee_reward_paisa' => $refereeReward,
            ]);
            if ($referrerReward > 0) {
                $this->wallets->grantPromo($this->wallets->customerWallet($locked->referrer), $referrerReward,
                    'referral:referrer:'.$locked->id, 'Referral reward');
            }
            if ($refereeReward > 0) {
                $this->wallets->grantPromo($this->wallets->customerWallet($locked->referee), $refereeReward,
                    'referral:referee:'.$locked->id, 'Referral welcome credit');
            }
            $locked->update(['status' => 'rewarded', 'rewarded_at' => now()]);
            $this->audit->log('marketing.referral_rewarded', $locked, actor: $actor);
            return $locked->fresh();
        });
    }

    public function void(User $admin, Referral $referral, string $reason): Referral
    {
        // Voiding a rewarded referral does not claw back promo already spent;
        // it blocks future reward and is audit-logged (documented policy).
        $referral->update(['status' => 'void', 'void_reason' => $reason]);
        $this->audit->log('marketing.referral_voided', $referral, actor: $admin, context: ['reason' => $reason]);
        return $referral;
    }

    public function summary(User $user): array
    {
        $code = $this->codeFor($user);
        $rows = Referral::query()->where('referrer_id', $user->id);
        return [
            'code' => $code->code, 'link' => $this->linkFor($user), 'enabled' => $this->enabled(),
            'referrer_reward_paisa' => (int) $this->settings->get('referrals.referrer_reward_paisa', 10000),
            'referee_reward_paisa' => (int) $this->settings->get('referrals.referee_reward_paisa', 5000),
            'qualifying_event' => (string) $this->settings->get('referrals.qualifying_event', 'first_paid'),
            'total' => (clone $rows)->count(),
            'rewarded' => (clone $rows)->where('status', 'rewarded')->count(),
            'pending' => (clone $rows)->whereIn('status', ['pending', 'flagged', 'qualified'])->count(),
            'earned_paisa' => (int) (clone $rows)->where('status', 'rewarded')->sum('referrer_reward_paisa'),
            'referrals' => (clone $rows)->latest('id')->limit(50)->get()->map(fn ($r) => self::present($r))->all(),
        ];
    }

    public static function present(Referral $r): array
    {
        return [
            'id' => $r->id, 'code' => $r->code, 'status' => $r->status, 'flags' => $r->flags ?? [],
            'referrer_id' => $r->referrer_id, 'referee_id' => $r->referee_id,
            'referrer_name' => $r->referrer?->name, 'referee_name' => $r->referee?->name,
            'qualifying_event' => $r->qualifying_event,
            'referrer_reward_paisa' => (int) $r->referrer_reward_paisa,
            'referee_reward_paisa' => (int) $r->referee_reward_paisa,
            'qualified_at' => $r->qualified_at?->toIso8601String(), 'rewarded_at' => $r->rewarded_at?->toIso8601String(),
            'void_reason' => $r->void_reason, 'created_at' => $r->created_at?->toIso8601String(),
        ];
    }
}
