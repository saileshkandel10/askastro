<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Identity\Contracts\OtpProvider;
use App\Modules\Identity\Exceptions\OtpUnavailableException;
use App\Modules\Identity\Models\OtpChallenge;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * OTP challenge lifecycle. Available only when ALL of: feature flag
 * otp_login is on, a provider is configured (otp.provider setting naming a
 * class in config askastro.otp_providers, with encrypted otp.api_key set),
 * or a real provider is bound in the container (tests / custom wiring).
 * Otherwise every entry point throws OtpUnavailableException -> 503.
 * Codes are stored hashed, expire after otp.expiry_minutes (default 5),
 * allow otp.max_attempts (default 5) guesses, and resends are cooled down
 * for 60 seconds per phone+purpose. The code is never returned or logged.
 */
class OtpService
{
    public const RESEND_COOLDOWN_SECONDS = 60;

    public function __construct(private readonly SettingsService $settings) {}

    public function provider(): OtpProvider
    {
        // Explicit container binding (tests, custom wiring) wins.
        if (app()->bound(OtpProvider::class)) {
            $bound = app(OtpProvider::class);
            if (! $bound instanceof NullOtpProvider) {
                return $bound;
            }
        }

        $key = trim((string) $this->settings->get('otp.provider', ''));
        $apiKey = trim((string) $this->settings->get('otp.api_key', ''));
        $class = $key !== '' ? (config('askastro.otp_providers', [])[$key] ?? null) : null;

        if ($class === null || ! is_string($class) || ! class_exists($class)
            || ! is_subclass_of($class, OtpProvider::class) || $apiKey === '') {
            return new NullOtpProvider;
        }

        return app()->makeWith($class, [
            'apiKey' => $apiKey,
            'senderId' => (string) $this->settings->get('otp.sender_id', ''),
        ]);
    }

    public function isAvailable(): bool
    {
        return feature_enabled('otp_login')
            && (bool) $this->settings->get('otp.enabled', true)
            && ! $this->provider() instanceof NullOtpProvider;
    }

    /** @throws OtpUnavailableException */
    public function assertAvailable(): void
    {
        if (! $this->isAvailable()) {
            throw new OtpUnavailableException(__('auth.otp.unavailable'));
        }
    }

    /**
     * Create a challenge and deliver the code via the provider.
     *
     * @throws OtpUnavailableException|ValidationException (cooldown)
     */
    public function request(
        string $phone,
        string $purpose,
        ?User $user = null,
        ?string $ipAddress = null,
        ?string $locale = null,
    ): OtpChallenge {
        $this->assertAvailable();

        $recent = OtpChallenge::query()
            ->where('phone', $phone)->where('purpose', $purpose)
            ->whereNull('verified_at')
            ->latest('id')->first();

        if ($recent !== null && $recent->created_at->gt(now()->subSeconds(self::RESEND_COOLDOWN_SECONDS))) {
            throw ValidationException::withMessages([
                'phone' => [__('auth.otp.cooldown')],
            ]);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiry = max(1, (int) $this->settings->get('otp.expiry_minutes', 5));
        $maxAttempts = max(1, (int) $this->settings->get('otp.max_attempts', 5));

        $challenge = OtpChallenge::create([
            'user_id' => $user?->id ?? User::query()->where('phone', $phone)->value('id'),
            'phone' => $phone,
            'purpose' => $purpose,
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'max_attempts' => $maxAttempts,
            'expires_at' => now()->addMinutes($expiry),
            'ip_address' => $ipAddress,
        ]);

        try {
            $this->provider()->send($phone, $code, $purpose, $locale);
        } catch (\Throwable $e) {
            // Delivery failed: the challenge must not remain verifiable.
            $challenge->delete();
            throw $e instanceof OtpUnavailableException
                ? $e
                : new OtpUnavailableException(__('auth.otp.unavailable'));
        }

        return $challenge;
    }

    /**
     * Verify a code for phone+purpose. Wrong guesses count as attempts;
     * expired/exhausted/mismatched-purpose challenges fail closed.
     *
     * @throws OtpUnavailableException|ValidationException
     */
    public function verify(string $phone, string $code, string $purpose): OtpChallenge
    {
        $this->assertAvailable();

        // Final-audit fix: lock the challenge row so concurrent guesses
        // cannot exceed max_attempts (check-then-increment race) and a
        // code cannot verify twice.
        // Outcome is returned, not thrown, inside the transaction so the
        // attempts increment commits before the validation error surfaces.
        $outcome = DB::transaction(function () use ($phone, $code, $purpose) {
            $challenge = OtpChallenge::query()
                ->where('phone', $phone)->where('purpose', $purpose)
                ->whereNull('verified_at')
                ->latest('id')->lockForUpdate()->first();

            if ($challenge === null || $challenge->isExpired()) {
                return ['error' => __('auth.otp.expired')];
            }
            if ($challenge->attemptsExhausted()) {
                return ['error' => __('auth.otp.attempts_exceeded')];
            }
            if (! Hash::check($code, $challenge->code_hash)) {
                $challenge->increment('attempts');

                return ['error' => $challenge->fresh()->attemptsExhausted()
                    ? __('auth.otp.attempts_exceeded')
                    : __('auth.otp.invalid')];
            }
            $challenge->forceFill(['verified_at' => now()])->save();

            return ['challenge' => $challenge];
        });

        if (isset($outcome['error'])) {
            throw ValidationException::withMessages(['code' => [$outcome['error']]]);
        }

        return $outcome['challenge'];
    }
}
