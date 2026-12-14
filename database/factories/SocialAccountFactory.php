<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Identity\Models\SocialAccount;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<SocialAccount> */
class SocialAccountFactory extends Factory
{
    protected $model = SocialAccount::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'provider' => fake()->randomElement(['google', 'facebook', 'apple']),
            'provider_user_id' => (string) fake()->unique()->numberBetween(100000, 999999999),
            'email' => fake()->safeEmail(),
            'avatar' => null,
            'access_token' => Str::random(40),
            'refresh_token' => Str::random(40),
            'token_expires_at' => now()->addHour(),
        ];
    }
}
