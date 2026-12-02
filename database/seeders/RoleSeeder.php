<?php

namespace Database\Seeders;

use App\Support\Access;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (array_keys(Access::PERMISSIONS) as $name) {
            Permission::findOrCreate($name, 'web');
        }
        foreach (Access::ROLES as $name => [, $perms]) {
            $role = Role::findOrCreate($name, 'web');
            $role->syncPermissions($perms === ['*'] ? [] : $perms);
        }
    }
}
