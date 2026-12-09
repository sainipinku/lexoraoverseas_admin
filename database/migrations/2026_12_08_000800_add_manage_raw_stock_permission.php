<?php

use App\Enums\PermissionKey;
use App\Enums\UserRole;
use App\Models\Permission;
use App\Models\RolePermission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('role_permissions')) {
            return;
        }

        $permission = Permission::query()->firstOrCreate(
            ['key' => PermissionKey::ManageRawStock->value],
            [
                'label' => PermissionKey::ManageRawStock->label(),
                'description' => 'Manually add, edit and clear raw stock balances with a Stock History reason.',
                'is_locked_for_non_super_admin' => false,
                'sort_order' => 9,
            ]
        );

        foreach ([
            UserRole::SuperAdmin->value => true,
            UserRole::Admin->value => true,
            UserRole::BottomTl->value => false,
            UserRole::TopTl->value => false,
            UserRole::MidTl->value => false,
        ] as $role => $allowed) {
            RolePermission::query()->firstOrCreate(
                [
                    'role' => $role,
                    'permission_id' => $permission->id,
                ],
                ['allowed' => $allowed]
            );
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        Permission::query()->where('key', PermissionKey::ManageRawStock->value)->delete();
    }
};
