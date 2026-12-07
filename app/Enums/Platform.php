<?php

namespace App\Enums;

enum Platform: string
{
    case Web = 'web';
    case Mobile = 'mobile';

    public function label(): string
    {
        return match ($this) {
            self::Web => 'Web panel',
            self::Mobile => 'Mobile app',
        };
    }
}
