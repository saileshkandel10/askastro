<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Identity\Models\UserDevice;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<UserDevice> */
class UserDeviceFactory extends Factory
{
    protected $model = UserDevice::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'device_name' => fake()->randomElement(['Chrome on Windows', 'Safari on iPhone', 'Android app']),
            'device_type' => fake()->randomElement(['web', 'android', 'ios']),
            'platform' => fake()->randomElement(['Windows', 'macOS', 'Android', 'iOS']),
            'browser' => fake()->randomElement(['Chrome', 'Firefox', 'Safari', null]),
            'ip_address' => fake()->ipv4(),
            'user_agent' => fake()->userAgent(),
            'session_id' => Str::random(40),
            'sanctum_token_id' => null,
            'last_seen_at' => now(),
            'revoked_at' => null,
        ];
    }

    public function revoked(): static
    {
        return $this->state(fn () => ['revoked_at' => now()]);
    }
}
