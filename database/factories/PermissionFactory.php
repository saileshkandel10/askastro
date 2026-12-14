<?php

namespace Database\Factories;

use App\Modules\Identity\Models\Permission;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Permission> */
class PermissionFactory extends Factory
{
    protected $model = Permission::class;

    public function definition(): array
    {
        $group = fake()->word();

        return [
            'name' => Str::headline($group).' '.fake()->word(),
            'slug' => $group.'.'.fake()->unique()->word(),
            'group' => $group,
            'description' => fake()->sentence(),
        ];
    }
}
