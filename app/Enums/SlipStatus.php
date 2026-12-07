<?php

namespace App\Enums;

enum SlipStatus: string
{
    case Pending = 'pending';
    case OnHold = 'on_hold';
    case Approved = 'approved';
    case SemiApproved = 'semi_approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::OnHold => 'On hold',
            self::Approved => 'Approved',
            self::SemiApproved => 'Semi-approved',
            self::Rejected => 'Rejected',
        };
    }
}
