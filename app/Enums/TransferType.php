<?php

namespace App\Enums;

enum TransferType: string
{
    case HouseTransfer = 'house_transfer';
    case DepartmentTransfer = 'department_transfer';
    case ClientSale = 'client_sale';
    case ClientSample = 'client_sample';

    public function label(): string
    {
        return match ($this) {
            self::HouseTransfer => 'House Transfer',
            self::DepartmentTransfer => 'Department Transfer',
            self::ClientSale => 'Sale to Client',
            self::ClientSample => 'Sample to Client',
        };
    }

    public function isInternal(): bool
    {
        return match ($this) {
            self::HouseTransfer, self::DepartmentTransfer => true,
            default => false,
        };
    }

    public function isExternal(): bool
    {
        return ! $this->isInternal();
    }
}
