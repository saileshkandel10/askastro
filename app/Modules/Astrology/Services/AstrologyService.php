<?php

namespace App\Modules\Astrology\Services;

use App\Models\User;
use App\Modules\Astrology\Contracts\AstrologyProviderInterface;
use App\Modules\Astrology\Exceptions\AstrologyProviderException;
use App\Modules\Astrology\Models\AstrologyCalculationLog;
use App\Modules\Astrology\Models\AstrologyReport;
use App\Modules\Astrology\Models\BirthProfile;
use App\Modules\Astrology\Providers\BuiltinAstrologyProvider;
use App\Modules\Astrology\Providers\VedicAstroApiProvider;
use App\Modules\Astrology\Support\BirthInput;
use App\Modules\Finance\Services\WalletService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Orchestrates astrology calculations: provider resolution from settings,
 * input-hash caching (admin-configurable TTL), usage/failure logging,
 * honest failure handling (fallback to built-in ONLY when an admin
 * explicitly allows it), report snapshots and wallet pricing.
 */
class AstrologyService
{
    public function __construct(
        private readonly AstrologySettings $settings,
        private readonly BuiltinAstrologyProvider $builtin,
        private readonly VedicAstroApiProvider $external,
        private readonly WalletService $wallets,
    ) {}

    public function provider(): AstrologyProviderInterface
    {
        return $this->settings->provider() === 'vedicastroapi' ? $this->external : $this->builtin;
    }

    /**
     * Run a provider operation with logging + failure policy.
     *
     * @template T
     *
     * @param  callable(AstrologyProviderInterface): T  $operation
     * @return T
     */
    public function run(string $operation, callable $callback, ?User $user = null, ?string $inputHash = null): mixed
    {
        $provider = $this->provider();
        $started = microtime(true);
        try {
            $result = $callback($provider);
            $this->log($user, $provider->key(), $operation, 'success', $inputHash, null, $started);

            return $result;
        } catch (AstrologyProviderException $e) {
            $this->log($user, $provider->key(), $operation, 'failure', $inputHash, $e->getMessage(), $started);
            if ($provider->key() !== 'builtin' && $this->settings->fallbackToBuiltin()) {
                $result = $callback($this->builtin);
                $this->log($user, 'builtin', $operation, 'fallback', $inputHash, $e->getMessage(), $started);

                return $result;
            }
            throw $e;
        }
    }

    /** Cached kundli calculation keyed by input hash + provider + ayanamsa. */
    public function kundliData(BirthInput $input, ?User $user = null, ?string $ayanamsa = null): array
    {
        $ayanamsa ??= $this->settings->ayanamsa();
        $hash = $input->hash($ayanamsa);
        $ttl = $this->settings->cacheTtlMinutes();
        $cacheKey = "astrology.kundli.{$this->provider()->key()}.{$hash}";

        if ($ttl > 0 && ($cached = Cache::get($cacheKey)) !== null) {
            $this->log($user, $this->provider()->key(), 'generate_kundli', 'cache_hit', $hash, null, microtime(true));

            return $cached;
        }

        $data = $this->run('generate_kundli', fn ($p) => $p->generateKundli($input, $ayanamsa), $user, $hash);
        if ($ttl > 0) {
            Cache::put($cacheKey, $data, now()->addMinutes($ttl));
        }

        return $data;
    }

    /**
     * Generate + persist a kundli report snapshot, debiting the wallet
     * when an admin-set price applies (free by default). The debit is
     * idempotent per report UUID and uses the immutable ledger.
     */
    public function generateKundliReport(User $user, BirthProfile $profile, ?string $chartStyle = null): AstrologyReport
    {
        $input = $profile->toBirthInput();
        $ayanamsa = $this->settings->ayanamsa();
        $data = $this->kundliData($input, $user, $ayanamsa);
        $price = $this->settings->kundliPricePaisa();
        $uuid = (string) Str::uuid();

        // Final-audit fix: debit + report creation are atomic (a create
        // failure previously left the customer charged with no report).
        return \Illuminate\Support\Facades\DB::transaction(function () use ($user, $profile, $price, $uuid, $data, $ayanamsa, $chartStyle, $input) {
        if ($price > 0) {
            $this->wallets->debitForService(
                $user, $price, "astrology:kundli:{$uuid}", 'Kundli report',
                AstrologyReport::class, null,
            );
        }

        return AstrologyReport::create([
            'uuid' => $uuid,
            'user_id' => $user->id,
            'birth_profile_id' => $profile->id,
            'type' => 'kundli',
            'provider' => $data['provider'] ?? $this->provider()->key(),
            'ayanamsa' => $ayanamsa,
            'chart_style' => $chartStyle === 'south' ? 'south' : ($chartStyle === 'north' ? 'north' : $this->settings->chartStyle()),
            'input_hash' => $input->hash($ayanamsa),
            'input' => $input->toArray(),
            'result' => $data,
            'price_paisa' => $price,
            'currency' => 'NPR',
        ]);
        });
    }

    public function generateMatchmakingReport(User $user, BirthProfile $a, BirthProfile $b): AstrologyReport
    {
        $ayanamsa = $this->settings->ayanamsa();
        $inputA = $a->toBirthInput();
        $inputB = $b->toBirthInput();
        $hash = hash('sha256', $inputA->hash($ayanamsa).'|'.$inputB->hash($ayanamsa));
        $data = $this->run(
            'get_matchmaking',
            fn ($p) => $p->getMatchmaking($inputA, $inputB, $ayanamsa),
            $user,
            $hash,
        );
        $price = $this->settings->matchmakingPricePaisa();
        $uuid = (string) Str::uuid();

        return \Illuminate\Support\Facades\DB::transaction(function () use ($user, $a, $b, $price, $uuid, $data, $ayanamsa, $hash, $inputA, $inputB) {
        if ($price > 0) {
            $this->wallets->debitForService(
                $user, $price, "astrology:matchmaking:{$uuid}", 'Matchmaking report',
                AstrologyReport::class, null,
            );
        }

        return AstrologyReport::create([
            'uuid' => $uuid,
            'user_id' => $user->id,
            'birth_profile_id' => $a->id,
            'second_birth_profile_id' => $b->id,
            'type' => 'matchmaking',
            'provider' => $data['provider'] ?? $this->provider()->key(),
            'ayanamsa' => $ayanamsa,
            'chart_style' => $this->settings->chartStyle(),
            'input_hash' => $hash,
            'input' => ['a' => $inputA->toArray(), 'b' => $inputB->toArray()],
            'result' => $data,
            'price_paisa' => $price,
            'currency' => 'NPR',
        ]);
        });
    }

    public function panchang(string $date, float $lat, float $lng, string $tz, ?string $place = null, ?User $user = null): array
    {
        $ayanamsa = $this->settings->ayanamsa();
        $hash = hash('sha256', json_encode(['panchang', $date, $lat, $lng, $tz, $ayanamsa]));
        $ttl = $this->settings->cacheTtlMinutes();
        $cacheKey = "astrology.panchang.{$this->provider()->key()}.{$hash}";
        if ($ttl > 0 && ($cached = Cache::get($cacheKey)) !== null) {
            return $cached;
        }
        $data = $this->run('get_panchang', fn ($p) => $p->getPanchang($date, $lat, $lng, $tz, $ayanamsa, $place), $user, $hash);
        if ($ttl > 0) {
            Cache::put($cacheKey, $data, now()->addMinutes($ttl));
        }

        return $data;
    }

    public function muhurat(string $date, float $lat, float $lng, string $tz, ?string $place = null, ?User $user = null): array
    {
        $ayanamsa = $this->settings->ayanamsa();
        $hash = hash('sha256', json_encode(['muhurat', $date, $lat, $lng, $tz, $ayanamsa]));

        return $this->run('get_muhurat', fn ($p) => $p->getMuhurat($date, $lat, $lng, $tz, $ayanamsa, $place), $user, $hash);
    }

    private function log(?User $user, string $provider, string $operation, string $status, ?string $hash, ?string $error, float $started): void
    {
        try {
            AstrologyCalculationLog::create([
                'user_id' => $user?->id,
                'provider' => $provider,
                'operation' => $operation,
                'status' => $status,
                'input_hash' => $hash,
                'error' => $error ? Str::limit($error, 1000) : null,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            ]);
        } catch (\Throwable) {
            // Logging must never break a calculation.
        }
    }
}
