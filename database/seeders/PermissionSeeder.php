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
        $definitions = [
            [
                'key' => PermissionKey::ApproveSlips->value,
                'label' => PermissionKey::ApproveSlips->label(),
                'description' => 'Approve or reject weighed slips from the inbox.',
                'is_locked_for_non_super_admin' => false,
                'sort_order' => 1,
            ],
            [
                'key' => PermissionKey::ApprovePart->value,
                'label' => PermissionKey::ApprovePart->label(),
                'description' => 'Semi-approve partial weights and hold remaining balance.',
                'is_locked_for_non_super_admin' => false,
                'sort_order' => 2,
            ],
            [
                'key' => PermissionKey::SeeStockHistory->value,
                'label' => PermissionKey::SeeStockHistory->label(),
                'description' => 'View the append-only stock history ledger.',
                'is_locked_for_non_super_admin' => false,
                'sort_order' => 3,
            ],
            [
                'key' => PermissionKey::ImportExcel->value,
                'label' => PermissionKey::ImportExcel->label(),
                'description' => 'Upload and import product/variant Excel sheets.',
                'is_locked_for_non_super_admin' => false,
                'sort_order' => 4,
            ],
            [
                'key' => PermissionKey::ManageUsers->value,
                'label' => PermissionKey::ManageUsers->label(),
                'description' => 'Create, edit and deactivate users.',
                'is_locked_for_non_super_admin' => false,
                'sort_order' => 5,
            ],
            [
                'key' => PermissionKey::ChangePermissions->value,
                'label' => PermissionKey::ChangePermissions->label(),
                'description' => 'Modify role, user and house permissions (SuperAdmin only).',
                'is_locked_for_non_super_admin' => true,
                'sort_order' => 6,
            ],
            [
                'key' => PermissionKey::ManageMasters->value,
                'label' => PermissionKey::ManageMasters->label(),
                'description' => 'Manage products, variants, clients, suppliers and delivery persons.',
                'is_locked_for_non_super_admin' => false,
                'sort_order' => 7,
            ],
            [
                'key' => PermissionKey::PostLedgerCorrection->value,
                'label' => PermissionKey::PostLedgerCorrection->label(),
                'description' => 'Append stock ledger correction entries with a reason.',
                'is_locked_for_non_super_admin' => false,
                'sort_order' => 8,
            ],
            [
                'key' => PermissionKey::ManageRawStock->value,
                'label' => PermissionKey::ManageRawStock->label(),
                'description' => 'Manually add, edit and clear raw stock balances with a Stock History reason.',
                'is_locked_for_non_super_admin' => false,
                'sort_order' => 9,
            ],
        ];

        $permissionsByKey = [];
        foreach ($definitions as $definition) {
            $permissionsByKey[$definition['key']] = Permission::query()->updateOrCreate(
                ['key' => $definition['key']],
                $definition
            );
        }

        $defaults = [
            UserRole::SuperAdmin->value => [
                PermissionKey::ApproveSlips->value => true,
                PermissionKey::ApprovePart->value => true,
                PermissionKey::SeeStockHistory->value => true,
                PermissionKey::ImportExcel->value => true,
                PermissionKey::ManageUsers->value => true,
                PermissionKey::ChangePermissions->value => true,
                PermissionKey::ManageMasters->value => true,
                PermissionKey::PostLedgerCorrection->value => true,
                PermissionKey::ManageRawStock->value => true,
            ],
            UserRole::Admin->value => [
                PermissionKey::ApproveSlips->value => true,
                PermissionKey::ApprovePart->value => true,
                PermissionKey::SeeStockHistory->value => true,
                PermissionKey::ImportExcel->value => true,
                PermissionKey::ManageUsers->value => false,
                PermissionKey::ChangePermissions->value => false,
                PermissionKey::ManageMasters->value => true,
                PermissionKey::PostLedgerCorrection->value => true,
                PermissionKey::ManageRawStock->value => true,
            ],
            UserRole::BottomTl->value => [
                PermissionKey::ApproveSlips->value => false,
                PermissionKey::ApprovePart->value => false,
                PermissionKey::SeeStockHistory->value => true,
                PermissionKey::ImportExcel->value => false,
                PermissionKey::ManageUsers->value => false,
                PermissionKey::ChangePermissions->value => false,
                PermissionKey::ManageMasters->value => false,
                PermissionKey::PostLedgerCorrection->value => false,
                PermissionKey::ManageRawStock->value => false,
            ],
            UserRole::TopTl->value => [
                PermissionKey::ApproveSlips->value => false,
                PermissionKey::ApprovePart->value => false,
                PermissionKey::SeeStockHistory->value => true,
                PermissionKey::ImportExcel->value => false,
                PermissionKey::ManageUsers->value => false,
                PermissionKey::ChangePermissions->value => false,
                PermissionKey::ManageMasters->value => false,
                PermissionKey::PostLedgerCorrection->value => false,
                PermissionKey::ManageRawStock->value => false,
            ],
            UserRole::MidTl->value => [
                PermissionKey::ApproveSlips->value => false,
                PermissionKey::ApprovePart->value => false,
                PermissionKey::SeeStockHistory->value => true,
                PermissionKey::ImportExcel->value => false,
                PermissionKey::ManageUsers->value => false,
                PermissionKey::ChangePermissions->value => false,
                PermissionKey::ManageMasters->value => false,
                PermissionKey::PostLedgerCorrection->value => false,
                PermissionKey::ManageRawStock->value => false,
            ],
        ];

        foreach ($defaults as $role => $matrix) {
            foreach ($matrix as $key => $allowed) {
                RolePermission::query()->updateOrCreate(
                    [
                        'role' => $role,
                        'permission_id' => $permissionsByKey[$key]->id,
                    ],
                    ['allowed' => $allowed]
                );
            }
        }
    }
}
