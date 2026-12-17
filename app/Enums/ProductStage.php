<?php

namespace App\Enums;

enum ProductStage: string
{
    case RawMaterial = 'raw_material';
    case SemiFinished = 'semi_finished';
    case Finished = 'finished';

    public function label(): string
    {
        return match ($this) {
            self::RawMaterial => 'Raw Material',
            self::SemiFinished => 'Semi-Finished',
            self::Finished => 'Finished Product',
        };
    }

    public function defaultBucket(): StockBucket
    {
        return match ($this) {
            self::RawMaterial => StockBucket::Raw,
            self::SemiFinished => StockBucket::HouseWork,
            self::Finished => StockBucket::Finished,
        };
    }
}
