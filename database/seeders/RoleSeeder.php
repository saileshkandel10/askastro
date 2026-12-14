<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Backward-compatible alias: roles are now seeded together with permissions
 * by RolePermissionSeeder (including legacy support/finance reconciliation).
 */
class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RolePermissionSeeder::class);
    }
}
