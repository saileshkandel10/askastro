<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Identity\Enums\AddressType;
use App\Modules\Identity\Models\UserAddress;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<UserAddress> */
class UserAddressFactory extends Factory
{
    protected $model = UserAddress::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => AddressType::Home,
            'label' => 'Home',
            'recipient_name' => fake()->name(),
            'phone' => fake()->numerify('+97798########'),
            'line1' => fake()->streetAddress(),
            'line2' => null,
            'city' => fake()->randomElement(['Kathmandu', 'Pokhara', 'Lalitpur', 'Bhaktapur']),
            'district' => fake()->word(),
            'postal_code' => fake()->numerify('#####'),
            'country_id' => null,
            'is_default' => false,
        ];
    }

    public function default(): static
    {
        return $this->state(fn () => ['is_default' => true]);
    }
}
