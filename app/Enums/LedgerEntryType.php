<?php

namespace App\Enums;

enum LedgerEntryType: string
{
    case In = 'in';
    case Out = 'out';
    case Correction = 'correction';

    public function label(): string
    {
        return match ($this) {
            self::In => 'In',
            self::Out => 'Out',
            self::Correction => 'Correction',
        };
    }
}
