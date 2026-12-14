<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Identity\Models\UserDevice;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Records user_devices on web + API login. last_seen_at is refreshed by
 * TouchDevice middleware at most every 5 minutes per device (documented
 * lightweight approach; no write per request).
 *
 * Revoking a web device marks it revoked (TouchDevice then logs that
 * session out on its next request, which works for any session driver)
 * and deletes the sessions-table row when present. Revoking an API device
 * deletes its Sanctum token.
 */
class DeviceTrackingService
{
    public function record(
        User $user,
        Request $request,
        ?string $sessionId = null,
        ?int $sanctumTokenId = null,
        ?string $deviceName = null,
    ): UserDevice {
        $parsed = self::parseUserAgent((string) $request->userAgent());

        $attributes = [
            'user_id' => $user->id,
            'device_name' => $deviceName ?: $parsed['device_name'],
            'device_type' => $parsed['device_type'],
            'platform' => $parsed['platform'],
            'browser' => $parsed['browser'],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'session_id' => $sessionId,
            'sanctum_token_id' => $sanctumTokenId,
            'last_seen_at' => now(),
            'revoked_at' => null,
        ];

        $existing = null;
        if ($sessionId !== null) {
            $existing = UserDevice::query()->where('user_id', $user->id)
                ->where('session_id', $sessionId)->first();
        } elseif ($sanctumTokenId !== null) {
            $existing = UserDevice::query()->where('user_id', $user->id)
                ->where('sanctum_token_id', $sanctumTokenId)->first();
        }

        if ($existing !== null) {
            $existing->fill($attributes)->save();

            return $existing;
        }

        return UserDevice::create($attributes);
    }

    /** @return Collection<int, UserDevice> */
    public function listFor(User $user)
    {
        return $user->devices()->active()
            ->orderByDesc('last_seen_at')->orderByDesc('id')->get();
    }

    public function revoke(UserDevice $device): void
    {
        if ($device->sanctum_token_id !== null) {
            PersonalAccessToken::query()->whereKey($device->sanctum_token_id)->delete();
        }

        if ($device->session_id !== null && Schema::hasTable('sessions')) {
            DB::table('sessions')->where('id', $device->session_id)->delete();
        }

        $device->forceFill(['revoked_at' => now()])->save();
    }

    /**
     * Revoke every active device except the current session/token.
     * Returns the number revoked.
     */
    public function revokeOthers(User $user, ?string $currentSessionId = null, ?int $currentTokenId = null, ?int $currentDeviceId = null): int
    {
        $devices = $user->devices()->active()->get()
            ->reject(fn (UserDevice $d) => ($currentDeviceId !== null && (int) $d->id === $currentDeviceId)
                || ($currentSessionId !== null && $d->session_id === $currentSessionId)
                || ($currentTokenId !== null && (int) $d->sanctum_token_id === $currentTokenId));

        foreach ($devices as $device) {
            $this->revoke($device);
        }

        // Also revoke Sanctum tokens that have no device row (legacy tokens),
        // except the current one.
        $user->tokens()
            ->when($currentTokenId !== null, fn ($q) => $q->whereKeyNot($currentTokenId))
            ->delete();

        return $devices->count();
    }

    public function touch(UserDevice $device, Request $request): void
    {
        if ($device->last_seen_at === null || $device->last_seen_at->lt(now()->subMinutes(5))) {
            $device->forceFill([
                'last_seen_at' => now(),
                'ip_address' => $request->ip(),
            ])->saveQuietly();
        }
    }

    /**
     * Deliberately simple UA parsing (no external dependency): enough to
     * label devices for the user, not analytics-grade.
     *
     * @return array{device_name: string, device_type: string, platform: ?string, browser: ?string}
     */
    public static function parseUserAgent(string $ua): array
    {
        $platform = match (true) {
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone'), str_contains($ua, 'iPad'), str_contains($ua, 'iOS') => 'iOS',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Macintosh'), str_contains($ua, 'Mac OS') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => null,
        };

        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/'), str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Chrome/'), str_contains($ua, 'CriOS') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            $ua === '' => null,
            default => 'Unknown',
        };

        $type = match (true) {
            str_contains($ua, 'iPad'), str_contains($ua, 'Tablet') => 'tablet',
            str_contains($ua, 'Mobile'), str_contains($ua, 'iPhone'), str_contains($ua, 'Android') => 'mobile',
            $ua === '' => 'api',
            default => 'desktop',
        };

        $name = trim(implode(' ', array_filter([$browser, $platform])));

        return [
            'device_name' => $name !== '' ? $name : __('auth.devices.unknown_device'),
            'device_type' => $type,
            'platform' => $platform,
            'browser' => $browser,
        ];
    }
}
