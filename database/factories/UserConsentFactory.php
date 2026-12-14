<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Identity\Models\UserConsent;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<UserConsent> */
class UserConsentFactory extends Factory
{
    protected $model = UserConsent::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'consent_type' => fake()->randomElement(UserConsent::TYPES),
            'version' => '1.0',
            'granted' => true,
            'ip_address' => fake()->ipv4(),
            'user_agent' => fake()->userAgent(),
            'granted_at' => now(),
            'revoked_at' => null,
        ];
    }

    public function revoked(): static
    {
        return $this->state(fn () => ['granted' => false, 'revoked_at' => now()]);
    }
}
