<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        foreach (RoleName::values() as $roleName) {
            Role::query()->firstOrCreate(['name' => $roleName]);
        }
    }
}
