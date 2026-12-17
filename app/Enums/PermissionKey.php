<?php

namespace App\Enums;

enum PermissionKey: string
{
    case SeeHome = 'see_home';
    case ScanLookup = 'scan_lookup';

    case ApproveSlips = 'approve_slips';
    case ApprovePart = 'approve_part';

    case SeeReceipts = 'see_receipts';
    case RecordCheckIn = 'record_check_in';
    case SeeRawStock = 'see_raw_stock';
    case ManageRawStock = 'manage_raw_stock';
    case SeeStockHistory = 'see_stock_history';
    case PostLedgerCorrection = 'post_ledger_correction';
    case SeeMixBatches = 'see_mix_batches';
    case SeeCuttingTasks = 'see_cutting_tasks';
    case ManageCuttingTasks = 'manage_cutting_tasks';
    case TransferHouseWork = 'transfer_house_work';
    case SeeTransfers = 'see_transfers';
    case RecordCheckOut = 'record_check_out';
    case ConfirmTransfersWeb = 'confirm_transfers_web';

    case SeeProducts = 'see_products';
    case ManageProducts = 'manage_products';
    case ImportExcel = 'import_excel';
    case SeeParties = 'see_parties';
    case ManageParties = 'manage_parties';
    case SeeDeliveryPersons = 'see_delivery_persons';
    case ManageDeliveryPersons = 'manage_delivery_persons';
    case SeeMachines = 'see_machines';
    case ManageMachines = 'manage_machines';

    case SeeUsers = 'see_users';
    case ManageUsers = 'manage_users';
    case ChangePermissions = 'change_permissions';
    case SeeHouses = 'see_houses';
    case ManageHouses = 'manage_houses';
    case SeeDepartments = 'see_departments';
    case ManageDepartments = 'manage_departments';

    case SeeAuditLogs = 'see_audit_logs';

    case WeighReceipts = 'weigh_receipts';
    case CreateMixBatches = 'create_mix_batches';
    case CreateTransfers = 'create_transfers';
    case ConfirmTransfers = 'confirm_transfers';

    public function label(): string
    {
        return match ($this) {
            self::SeeHome => 'See Home',
            self::ScanLookup => 'Scan & identifier lookup',
            self::ApproveSlips => 'Approve slips',
            self::ApprovePart => 'Approve part',
            self::SeeReceipts => 'See receipts',
            self::RecordCheckIn => 'Record check-in & receipts',
            self::SeeRawStock => 'See raw stock',
            self::ManageRawStock => 'Manage raw stock',
            self::SeeStockHistory => 'See stock history',
            self::PostLedgerCorrection => 'Post ledger correction',
            self::SeeMixBatches => 'See mix batches',
            self::SeeCuttingTasks => 'See cutting tasks',
            self::ManageCuttingTasks => 'Assign & complete cutting tasks',
            self::TransferHouseWork => 'Transfer cut material to house-work stock',
            self::SeeTransfers => 'See transfers & check-out',
            self::RecordCheckOut => 'Record check-out & dispatches',
            self::ConfirmTransfersWeb => 'Confirm inbound transfers (Web)',
            self::SeeProducts => 'See products & variants',
            self::ManageProducts => 'Manage products & variants',
            self::ImportExcel => 'Import Excel',
            self::SeeParties => 'See clients & suppliers',
            self::ManageParties => 'Manage clients & suppliers',
            self::SeeDeliveryPersons => 'See delivery persons',
            self::ManageDeliveryPersons => 'Manage delivery persons',
            self::SeeMachines => 'See machines',
            self::ManageMachines => 'Manage machines',
            self::SeeUsers => 'See users',
            self::ManageUsers => 'Manage users',
            self::ChangePermissions => 'Change permissions',
            self::SeeHouses => 'See houses',
            self::ManageHouses => 'Manage houses',
            self::SeeDepartments => 'See departments & TL links',
            self::ManageDepartments => 'Manage departments & TL links',
            self::SeeAuditLogs => 'See Who Did What',
            self::WeighReceipts => 'Weigh & log receipts (Mobile)',
            self::CreateMixBatches => 'Create mix batches (Mobile)',
            self::CreateTransfers => 'Dispatch transfers & sales (Mobile)',
            self::ConfirmTransfers => 'Confirm inbound transfers (Mobile)',
        };
    }

    public function section(): string
    {
        return match ($this) {
            self::SeeHome, self::ScanLookup => 'START',
            self::ApproveSlips, self::ApprovePart => 'APPROVALS',
            self::SeeReceipts,
            self::RecordCheckIn,
            self::SeeRawStock,
            self::ManageRawStock,
            self::SeeStockHistory,
            self::PostLedgerCorrection,
            self::SeeMixBatches,
            self::SeeCuttingTasks,
            self::ManageCuttingTasks,
            self::TransferHouseWork,
            self::SeeTransfers,
            self::RecordCheckOut,
            self::ConfirmTransfersWeb => 'STOCK',
            self::SeeProducts,
            self::ManageProducts,
            self::ImportExcel,
            self::SeeParties,
            self::ManageParties,
            self::SeeDeliveryPersons,
            self::ManageDeliveryPersons,
            self::SeeMachines,
            self::ManageMachines => 'MASTERS',
            self::SeeUsers,
            self::ManageUsers,
            self::ChangePermissions,
            self::SeeHouses,
            self::ManageHouses,
            self::SeeDepartments,
            self::ManageDepartments => 'PEOPLE & PLACES',
            self::SeeAuditLogs => 'HISTORY',
            self::WeighReceipts,
            self::CreateMixBatches,
            self::CreateTransfers,
            self::ConfirmTransfers => 'MOBILE TL APP',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::SeeHome => 'View the Home summary dashboard and KPI cards.',
            self::ScanLookup => 'Scan or search agreed product identifiers, SKUs, slips, batches, cutting tasks, and memos.',
            self::ApproveSlips => 'Approve full weight or reject weighed slips from Approval Inbox.',
            self::ApprovePart => 'Semi-approve partial weights and hold or resolve held balance.',
            self::SeeReceipts => 'View received material receipts and weighed slips.',
            self::RecordCheckIn => 'Manually record material check-in receipts, purchase/sample details, and slips.',
            self::SeeRawStock => 'View raw and house-work stock balances across houses and departments.',
            self::ManageRawStock => 'Manually add, edit and clear raw stock balances with a Stock History reason.',
            self::SeeStockHistory => 'View the append-only stock history ledger.',
            self::PostLedgerCorrection => 'Append stock ledger correction entries with a reason.',
            self::SeeMixBatches => 'View mix batches, slip provenance and wastage details.',
            self::SeeCuttingTasks => 'View pending and completed machine cutting tasks.',
            self::ManageCuttingTasks => 'Assign cutting tasks and record machine-wise issued, consumed, output, balance and wastage.',
            self::TransferHouseWork => 'Transfer completed cut output into available house-work stock.',
            self::SeeTransfers => 'View in-transit transfers, client sales, samples and confirmation memos.',
            self::RecordCheckOut => 'Manually dispatch material to receiving departments, houses or external clients/samples.',
            self::ConfirmTransfersWeb => 'Verify and confirm receipt of in-transit transfers from the web panel.',
            self::SeeProducts => 'View products, stages, variants, colours, costing rates and component BOM.',
            self::ManageProducts => 'Create and edit products, stages, identifiers, costing rates and component BOM.',
            self::ImportExcel => 'Upload and import product/variant/opening-stock/costing Excel sheets.',
            self::SeeParties => 'View clients and suppliers directory.',
            self::ManageParties => 'Create and edit clients and suppliers.',
            self::SeeDeliveryPersons => 'View delivery persons and recent deliveries.',
            self::ManageDeliveryPersons => 'Create and edit delivery persons and house assignments.',
            self::SeeMachines => 'View cutting and production machines.',
            self::ManageMachines => 'Create, edit, activate/deactivate and delete machines.',
            self::SeeUsers => 'View web and mobile user accounts.',
            self::ManageUsers => 'Create, edit, activate/deactivate, delete/restore users and reset passwords.',
            self::ChangePermissions => 'Modify role, user and house permissions (SuperAdmin only).',
            self::SeeHouses => 'View warehouse houses and stock totals.',
            self::ManageHouses => 'Create, edit, activate/deactivate, delete and restore houses.',
            self::SeeDepartments => 'View departments and Team Leader house assignments.',
            self::ManageDepartments => 'Create, edit, activate/deactivate, delete/restore departments and TL links.',
            self::SeeAuditLogs => 'View the immutable Who Did What audit trail.',
            self::WeighReceipts => 'Weigh slips, scan slips and log receipts on the mobile app.',
            self::CreateMixBatches => 'Mix approved slips into batches on the mobile app.',
            self::CreateTransfers => 'Dispatch house/department transfers and client sales/samples on the mobile app.',
            self::ConfirmTransfers => 'Confirm receipt of in-transit house transfers on the mobile app.',
        };
    }

    public function isLockedForNonSuperAdmin(): bool
    {
        return $this === self::ChangePermissions;
    }

    public function defaultForRole(UserRole $role): bool
    {
        if ($role === UserRole::SuperAdmin) {
            return true;
        }

        if ($role === UserRole::Admin) {
            return match ($this) {
                self::SeeHome,
                self::ScanLookup,
                self::ApproveSlips,
                self::ApprovePart,
                self::SeeReceipts,
                self::RecordCheckIn,
                self::SeeRawStock,
                self::ManageRawStock,
                self::SeeStockHistory,
                self::PostLedgerCorrection,
                self::SeeMixBatches,
                self::SeeCuttingTasks,
                self::ManageCuttingTasks,
                self::TransferHouseWork,
                self::SeeTransfers,
                self::RecordCheckOut,
                self::ConfirmTransfersWeb,
                self::SeeProducts,
                self::ManageProducts,
                self::ImportExcel,
                self::SeeParties,
                self::ManageParties,
                self::SeeDeliveryPersons,
                self::ManageDeliveryPersons,
                self::SeeMachines,
                self::ManageMachines,
                self::SeeAuditLogs => true,
                default => false,
            };
        }

        if ($role === UserRole::BottomTl) {
            return match ($this) {
                self::ScanLookup,
                self::SeeStockHistory,
                self::SeeCuttingTasks,
                self::ManageCuttingTasks,
                self::TransferHouseWork,
                self::WeighReceipts,
                self::CreateMixBatches,
                self::CreateTransfers,
                self::ConfirmTransfers => true,
                default => false,
            };
        }

        return $this === self::SeeStockHistory;
    }
}
