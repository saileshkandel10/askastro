<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Identity\Models\UserProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<UserProfile> */
class UserProfileFactory extends Factory
{
    protected $model = UserProfile::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'display_name' => fake()->name(),
            'gender' => fake()->randomElement(['female', 'male', 'other', 'prefer_not_to_say']),
            'date_of_birth' => fake()->dateTimeBetween('-70 years', '-18 years')->format('Y-m-d'),
            'bio' => fake()->paragraph(),
            'avatar_path' => null,
            'country_id' => null,
            'timezone' => 'Asia/Kathmandu',
            'locale' => 'en',
        ];
    }
}
