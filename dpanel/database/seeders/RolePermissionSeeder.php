<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Support\RolePermissions;
use App\Support\UserAccessCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * The names of the three kinds of account. Permissions are per user.
     */
    public function run(): void
    {
        // Migrate legacy role name to the current one.
        DB::table('users')->where('role', 'general_user')->update(['role' => 'general']);

        foreach (RolePermissions::ROLES as $roleName) {
            Role::findOrCreate($roleName);
        }

        UserAccessCache::invalidate();
    }
}
