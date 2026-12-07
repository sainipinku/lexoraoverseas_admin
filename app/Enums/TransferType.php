<?php

namespace App\Enums;

enum TransferType: string
{
    case HouseTransfer = 'house_transfer';
    case ClientSale = 'client_sale';

    public function label(): string
    {
        return match ($this) {
            self::HouseTransfer => 'House Transfer',
            self::ClientSale => 'Sale to Client',
        };
    }
}
