<?php

namespace Database\Seeders;

use App\Enums\PermissionKey;
use App\Enums\UserRole;
use App\Models\Permission;
use App\Models\RolePermission;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        Permission::query()->where('key', 'manage_masters')->delete();

        $permissionsByKey = [];
        foreach (PermissionKey::cases() as $index => $key) {
            $permissionsByKey[$key->value] = Permission::query()->updateOrCreate(
                ['key' => $key->value],
                [
                    'label' => $key->label(),
                    'description' => $key->description(),
                    'is_locked_for_non_super_admin' => $key->isLockedForNonSuperAdmin(),
                    'sort_order' => $index + 1,
                ]
            );
        }

        foreach (UserRole::cases() as $role) {
            foreach (PermissionKey::cases() as $key) {
                RolePermission::query()->updateOrCreate(
                    [
                        'role' => $role->value,
                        'permission_id' => $permissionsByKey[$key->value]->id,
                    ],
                    ['allowed' => $key->defaultForRole($role)]
                );
            }
        }
    }
}
