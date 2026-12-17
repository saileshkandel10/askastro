<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Support\Facades\Crypt;
use InvalidArgumentException;

/**
 * Phase 11 TOTP MFA (RFC 6238, SHA-1, 30s period, 6 digits — the
 * authenticator-app standard). Secrets and recovery-code hashes are
 * stored encrypted at rest; recovery codes themselves are shown once
 * and only their SHA-256 hashes are kept. Codes are single-use per
 * timestep (replay protection via two_factor_last_timestep).
 */
class TwoFactorService
{
    private const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public function __construct(private readonly SettingsService $settings) {}

    public function isEnabled(User $user): bool
    {
        return $user->two_factor_confirmed_at !== null
            && ! empty($user->two_factor_secret);
    }

    /** Privileged users must enroll when the admin setting/env says so. */
    public function enforcementRequired(User $user): bool
    {
        if ($this->isEnabled($user)) {
            return false;
        }
        $enforce = $this->settings->get('security.mfa_enforce_privileged', null);
        $enforce = $enforce === null ? (bool) config('security.mfa_enforce_privileged', false) : (bool) $enforce;
        if (! $enforce) {
            return false;
        }

        return $user->hasAnyRole(['super_admin', 'admin']);
    }

    /**
     * Start (or restart) enrollment: stores a fresh unconfirmed secret
     * and returns it with the otpauth:// provisioning URI for QR entry.
     * The secret is only ever returned to the enrolling user.
     *
     * @return array{secret: string, otpauth_uri: string}
     */
    public function beginEnrollment(User $user): array
    {
        $secret = $this->generateSecret();
        $user->forceFill([
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_confirmed_at' => null,
            'two_factor_last_timestep' => null,
        ])->save();

        $issuer = (string) config('security.mfa_issuer', 'ASK ASTRO');
        $label = rawurlencode($issuer.':'.($user->email ?: 'user-'.$user->id));
        $uri = 'otpauth://totp/'.$label.'?secret='.$secret
            .'&issuer='.rawurlencode($issuer).'&algorithm=SHA1&digits=6&period=30';

        return ['secret' => $secret, 'otpauth_uri' => $uri];
    }

    /**
     * Confirm enrollment with a valid code; returns plaintext recovery
     * codes (shown once). Null when the code is wrong.
     *
     * @return list<string>|null
     */
    public function confirmEnrollment(User $user, string $code): ?array
    {
        if (empty($user->two_factor_secret) || ! $this->verifyCode($user, $code)) {
            return null;
        }
        $codes = $this->generateRecoveryCodes();
        $user->forceFill([
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => Crypt::encryptString(json_encode(
                array_map(fn ($c) => hash('sha256', $this->normalizeRecoveryCode($c)), $codes)
            )),
        ])->save();

        return $codes;
    }

    public function disable(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_timestep' => null,
        ])->save();
    }

    /** @return list<string> fresh plaintext recovery codes (shown once) */
    public function regenerateRecoveryCodes(User $user): array
    {
        $codes = $this->generateRecoveryCodes();
        $user->forceFill([
            'two_factor_recovery_codes' => Crypt::encryptString(json_encode(
                array_map(fn ($c) => hash('sha256', $this->normalizeRecoveryCode($c)), $codes)
            )),
        ])->save();

        return $codes;
    }

    /**
     * Verify a TOTP code (window ±1 step) with replay protection: a
     * timestep that has already been accepted is never accepted again.
     */
    public function verifyCode(User $user, string $code): bool
    {
        if ($user->exists) {
            $user->refresh();
        }
        $code = preg_replace('/\s+/', '', trim($code));
        if (! preg_match('/^\d{6}$/', $code) || empty($user->two_factor_secret)) {
            return false;
        }
        try {
            $secret = Crypt::decryptString($user->two_factor_secret);
        } catch (\Throwable) {
            return false;
        }
        $current = intdiv(time(), 30);
        foreach ([$current - 1, $current, $current + 1] as $timestep) {
            if ($user->two_factor_last_timestep !== null && $timestep <= (int) $user->two_factor_last_timestep) {
                continue;
            }
            if (hash_equals($this->codeForTimestep($secret, $timestep), $code)) {
                $user->forceFill(['two_factor_last_timestep' => $timestep])->save();

                return true;
            }
        }

        return false;
    }

    /** Verify (and consume) a single-use recovery code. */
    public function verifyRecoveryCode(User $user, string $code): bool
    {
        if ($user->exists) {
            $user->refresh();
        }
        if (empty($user->two_factor_recovery_codes)) {
            return false;
        }
        try {
            $hashes = json_decode(Crypt::decryptString($user->two_factor_recovery_codes), true) ?: [];
        } catch (\Throwable) {
            return false;
        }
        $candidate = hash('sha256', $this->normalizeRecoveryCode($code));
        foreach ($hashes as $i => $hash) {
            if (hash_equals((string) $hash, $candidate)) {
                unset($hashes[$i]);
                $user->forceFill([
                    'two_factor_recovery_codes' => Crypt::encryptString(json_encode(array_values($hashes))),
                ])->save();

                return true;
            }
        }

        return false;
    }

    /** Login challenge: TOTP code or recovery code. */
    public function verifyChallenge(User $user, string $code): bool
    {
        return $this->verifyCode($user, $code) || $this->verifyRecoveryCode($user, $code);
    }

    public function generateSecret(int $bytes = 20): string
    {
        return $this->base32Encode(random_bytes($bytes));
    }

    public function codeForTimestep(string $base32Secret, int $timestep): string
    {
        $key = $this->base32Decode($base32Secret);
        $counter = pack('J', $timestep);
        $hash = hash_hmac('sha1', $counter, $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $binary = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        return str_pad((string) ($binary % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** @return list<string> */
    private function generateRecoveryCodes(int $count = 8): array
    {
        $codes = [];
        for ($i = 0; $i < $count; $i++) {
            $raw = strtoupper(bin2hex(random_bytes(5))); // 10 hex chars
            $codes[] = substr($raw, 0, 5).'-'.substr($raw, 5, 5);
        }

        return $codes;
    }

    private function normalizeRecoveryCode(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim($code)));
    }

    private function base32Encode(string $data): string
    {
        $bits = '';
        foreach (str_split($data) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::BASE32[bindec(str_pad($chunk, 5, '0', STR_PAD_RIGHT))];
        }

        return $out;
    }

    private function base32Decode(string $secret): string
    {
        $secret = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $secret));
        $bits = '';
        foreach (str_split($secret) as $char) {
            $pos = strpos(self::BASE32, $char);
            if ($pos === false) {
                throw new InvalidArgumentException('Invalid base32 secret.');
            }
            $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }

        return $out;
    }
}
