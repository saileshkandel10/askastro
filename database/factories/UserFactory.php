<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'locale' => 'en',
            'phone' => null,
            'status' => UserStatus::Active,
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function superAdmin(): static
    {
        return $this->withRole('super_admin');
    }

    public function admin(): static
    {
        return $this->withRole('admin');
    }

    public function customer(): static
    {
        return $this->withRole('customer');
    }

    public function astrologer(): static
    {
        return $this->withRole('astrologer');
    }

    public function suspended(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => UserStatus::Suspended,
        ]);
    }

    public function deactivated(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => UserStatus::Deactivated,
        ]);
    }

    /**
     * Attach a role by slug, creating the role row if it was not seeded.
     * Note: a factory-created role has no permissions; seed
     * RolePermissionSeeder when permission checks matter.
     */
    public function withRole(string $slug): static
    {
        return $this->afterCreating(function (User $user) use ($slug): void {
            $role = Role::query()->firstOrCreate(
                ['slug' => $slug],
                ['name' => Str::headline($slug)],
            );
            $user->roles()->syncWithoutDetaching([$role->id => ['assigned_at' => now()]]);
        });
    }
}
