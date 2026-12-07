<?php

namespace App\Enums;

enum UserRole: string
{
    case SuperAdmin = 'super_admin';
    case Admin = 'admin';
    case BottomTl = 'bottom_tl';
    case TopTl = 'top_tl';
    case MidTl = 'mid_tl';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'SuperAdmin',
            self::Admin => 'Admin',
            self::BottomTl => 'Bottom TL',
            self::TopTl => 'Top TL',
            self::MidTl => 'Mid TL',
        };
    }

    public function isWebRole(): bool
    {
        return match ($this) {
            self::SuperAdmin, self::Admin => true,
            default => false,
        };
    }

    public function isTeamLeader(): bool
    {
        return ! $this->isWebRole();
    }

    public function defaultPlatform(): Platform
    {
        return $this->isWebRole() ? Platform::Web : Platform::Mobile;
    }

    public function defaultDepartmentCode(): ?DepartmentCode
    {
        return match ($this) {
            self::BottomTl => DepartmentCode::BottomFloor,
            self::TopTl => DepartmentCode::TopFloor,
            self::MidTl => DepartmentCode::MidFloor,
            default => null,
        };
    }
}
