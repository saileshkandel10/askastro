<?php
namespace App\Modules\Mobile\Services;
use App\Models\User;
use App\Modules\Mobile\Models\MobileDevice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Native device registration. A push token identifies one app install:
 * when it is registered to a (possibly different) account, it is detached
 * from every other row so notifications never reach the previous user.
 * Sending is NOT implemented here — no FCM/APNs credentials exist yet;
 * tokens are stored ready for the sender (see docs/mobile/push-deeplinks.md).
 */
class MobileDeviceService {
    public function register(User $user, array $data): MobileDevice {
        return DB::transaction(function () use ($user, $data) {
            if (!empty($data['push_token'])) {
                MobileDevice::query()->where('push_token', $data['push_token'])
                    ->where(fn ($q) => $q->where('user_id', '!=', $user->id)
                        ->orWhere('device_id', '!=', $data['device_id']))
                    ->update(['push_token' => null]);
            }
            return MobileDevice::query()->updateOrCreate(
                ['user_id' => $user->id, 'device_id' => $data['device_id']],
                array_merge($data, ['last_seen_at' => now()]),
            );
        });
    }
    public function update(User $user, string $deviceId, array $data): ?MobileDevice {
        $device = $user->mobileDevices()->where('device_id', $deviceId)->first();
        if ($device === null) return null;
        return $this->register($user, array_merge(['device_id' => $deviceId,
            'platform' => $device->platform], $data));
    }
    public function unregister(User $user, string $deviceId): bool {
        return $user->mobileDevices()->where('device_id', $deviceId)->delete() > 0;
    }
    /** @return Collection<int, MobileDevice> */
    public function listFor(User $user): Collection {
        return $user->mobileDevices()->orderByDesc('last_seen_at')->get();
    }
    public function revokeAllFor(User $user): int {
        return $user->mobileDevices()->delete();
    }
}
