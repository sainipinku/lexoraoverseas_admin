<?php

use App\Enums\PermissionKey;
use App\Enums\UserRole;
use App\Models\Permission;
use App\Models\RolePermission;
use App\Services\Auth\PermissionService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('role_permissions')) {
            return;
        }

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

        try {
            app(PermissionService::class)->invalidateRbacCache();
        } catch (\Throwable) {
        }
    }

    public function down(): void
    {
        // Non-destructive rollback leaves existing permissions intact.
    }
};
