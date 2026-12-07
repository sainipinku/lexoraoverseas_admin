<?php

namespace App\Enums;

enum DepartmentCode: string
{
    case BottomFloor = 'bottom_floor';
    case TopFloor = 'top_floor';
    case MidFloor = 'mid_floor';

    public function label(): string
    {
        return match ($this) {
            self::BottomFloor => 'Bottom Floor',
            self::TopFloor => 'Top Floor',
            self::MidFloor => 'Mid Floor',
        };
    }
}
