<?php

namespace App\Enums;

enum ReceiptPurpose: string
{
    case Purchase = 'purchase';
    case Sample = 'sample';
    case ClientReturn = 'client_return';
    case Opening = 'opening';
    case TransferIn = 'transfer_in';

    public function label(): string
    {
        return match ($this) {
            self::Purchase => 'Purchase',
            self::Sample => 'Sample',
            self::ClientReturn => 'Client Return',
            self::Opening => 'Opening Stock',
            self::TransferIn => 'Transfer In',
        };
    }
}
