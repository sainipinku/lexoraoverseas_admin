<?php

namespace App\Enums;

enum TransferStatus: string
{
    case InTransit = 'in_transit';
    case Confirmed = 'confirmed';
    case SentToClient = 'sent_to_client';

    public function label(): string
    {
        return match ($this) {
            self::InTransit => 'Waiting for confirmation',
            self::Confirmed => 'Confirmed',
            self::SentToClient => 'Sent to client',
        };
    }
}
