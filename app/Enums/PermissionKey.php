<?php

namespace App\Enums;

enum PermissionKey: string
{
    case ApproveSlips = 'approve_slips';
    case ApprovePart = 'approve_part';
    case SeeStockHistory = 'see_stock_history';
    case ImportExcel = 'import_excel';
    case ManageUsers = 'manage_users';
    case ChangePermissions = 'change_permissions';
    case ManageMasters = 'manage_masters';
    case PostLedgerCorrection = 'post_ledger_correction';

    public function label(): string
    {
        return match ($this) {
            self::ApproveSlips => 'Approve slips',
            self::ApprovePart => 'Approve part',
            self::SeeStockHistory => 'See stock history',
            self::ImportExcel => 'Import Excel',
            self::ManageUsers => 'Manage users',
            self::ChangePermissions => 'Change permissions',
            self::ManageMasters => 'Manage masters',
            self::PostLedgerCorrection => 'Post ledger correction',
        };
    }

    public function isLockedForNonSuperAdmin(): bool
    {
        return $this === self::ChangePermissions;
    }
}
