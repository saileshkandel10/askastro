<?php

namespace Database\Factories;

use App\Modules\Identity\Models\OtpChallenge;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/** @extends Factory<OtpChallenge> */
class OtpChallengeFactory extends Factory
{
    protected $model = OtpChallenge::class;

    /** Plaintext code the default factory hash corresponds to (tests only). */
    public const CODE = '123456';

    public function definition(): array
    {
        return [
            'user_id' => null,
            'phone' => fake()->numerify('+97798########'),
            'purpose' => 'login',
            'code_hash' => Hash::make(self::CODE),
            'attempts' => 0,
            'max_attempts' => 5,
            'expires_at' => now()->addMinutes(5),
            'verified_at' => null,
            'ip_address' => fake()->ipv4(),
        ];
    }

    public function expired(): static
    {
        return $this->state(fn () => ['expires_at' => now()->subMinute()]);
    }

    public function verified(): static
    {
        return $this->state(fn () => ['verified_at' => now()]);
    }
}
