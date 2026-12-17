<?php

use App\Enums\PermissionKey;
use App\Enums\UserRole;
use App\Models\HousePermissionOverride;
use App\Models\Permission;
use App\Models\RolePermission;
use App\Models\UserPermissionOverride;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('role_permissions')) {
            return;
        }

        $legacyManageMasters = Permission::query()->where('key', 'manage_masters')->first();

        $permissionsByKey = [];
        foreach (PermissionKey::cases() as $index => $key) {
            $permission = Permission::query()->updateOrCreate(
                ['key' => $key->value],
                [
                    'label' => $key->label(),
                    'description' => $key->description(),
                    'is_locked_for_non_super_admin' => $key->isLockedForNonSuperAdmin(),
                    'sort_order' => $index + 1,
                ]
            );
            $permissionsByKey[$key->value] = $permission;

            foreach (UserRole::cases() as $role) {
                RolePermission::query()->firstOrCreate(
                    [
                        'role' => $role->value,
                        'permission_id' => $permission->id,
                    ],
                    ['allowed' => $key->defaultForRole($role)]
                );
            }
        }

        if ($legacyManageMasters) {
            $targetKeys = [
                PermissionKey::ManageProducts->value,
                PermissionKey::ManageParties->value,
                PermissionKey::ManageDeliveryPersons->value,
            ];

            $legacyRoles = RolePermission::query()
                ->where('permission_id', $legacyManageMasters->id)
                ->get();
            foreach ($legacyRoles as $lr) {
                foreach ($targetKeys as $targetKey) {
                    RolePermission::query()->updateOrCreate(
                        ['role' => $lr->role->value, 'permission_id' => $permissionsByKey[$targetKey]->id],
                        ['allowed' => (bool) $lr->allowed]
                    );
                }
            }

            if (Schema::hasTable('user_permission_overrides')) {
                $legacyUserOverrides = UserPermissionOverride::query()
                    ->where('permission_id', $legacyManageMasters->id)
                    ->get();
                foreach ($legacyUserOverrides as $luo) {
                    foreach ($targetKeys as $targetKey) {
                        UserPermissionOverride::query()->updateOrCreate(
                            ['user_id' => $luo->user_id, 'permission_id' => $permissionsByKey[$targetKey]->id],
                            ['allowed' => (bool) $luo->allowed]
                        );
                    }
                }
            }

            if (Schema::hasTable('house_permission_overrides')) {
                $legacyHouseOverrides = HousePermissionOverride::query()
                    ->where('permission_id', $legacyManageMasters->id)
                    ->get();
                foreach ($legacyHouseOverrides as $lho) {
                    foreach ($targetKeys as $targetKey) {
                        HousePermissionOverride::query()->updateOrCreate(
                            [
                                'house_id' => $lho->house_id,
                                'role' => $lho->role->value,
                                'permission_id' => $permissionsByKey[$targetKey]->id,
                            ],
                            ['allowed' => (bool) $lho->allowed]
                        );
                    }
                }
            }

            $legacyManageMasters->delete();
        }
    }

    public function down(): void
    {
        // Non-destructive rollback intentionally leaves existing permission rows intact.
    }
};
