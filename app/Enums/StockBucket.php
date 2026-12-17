<?php

namespace App\Enums;

enum StockBucket: string
{
    case Raw = 'raw';
    case HouseWork = 'house_work';
    case Finished = 'finished';

    public function label(): string
    {
        return match ($this) {
            self::Raw => 'Raw Stock',
            self::HouseWork => 'House-Work Stock',
            self::Finished => 'Finished Stock',
        };
    }
}
