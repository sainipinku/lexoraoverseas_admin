<?php

namespace App\Services\Auth;

use App\Enums\PermissionKey;
use App\Enums\UserRole;
use App\Models\House;
use App\Models\HousePermissionOverride;
use App\Models\Permission;
use App\Models\RolePermission;
use App\Models\User;
use App\Models\UserPermissionOverride;
use App\Services\Cache\StockDeskCacheService;

class PermissionService
{
    public function __construct(
        private readonly StockDeskCacheService $cache,
    ) {}

    public function hasPermission(User $user, PermissionKey|string $permission, ?int $houseId = null): bool
    {
        if ($user->trashed() || ! $user->is_active) {
            return false;
        }

        $key = $permission instanceof PermissionKey ? $permission : PermissionKey::tryFrom($permission);
        if (! $key) {
            return false;
        }

        if ($user->role === UserRole::SuperAdmin) {
            return true;
        }

        if ($key->isLockedForNonSuperAdmin()) {
            return false;
        }

        $cacheKey = sprintf('user:%d:perm:%s:house:%s', $user->id, $key->value, $houseId ?? 'all');

        return (bool) $this->cache->remember('rbac', $cacheKey, 300, function () use ($user, $key, $houseId): bool {
            $perm = Permission::query()->where('key', $key->value)->first();
            if (! $perm) {
                return false;
            }

            $userOverride = UserPermissionOverride::query()
                ->where('user_id', $user->id)
                ->where('permission_id', $perm->id)
                ->first();

            if ($userOverride !== null) {
                return (bool) $userOverride->allowed;
            }

            if ($houseId !== null) {
                $houseOverride = HousePermissionOverride::query()
                    ->where('house_id', $houseId)
                    ->where('role', $user->role->value)
                    ->where('permission_id', $perm->id)
                    ->first();

                if ($houseOverride !== null) {
                    return (bool) $houseOverride->allowed;
                }
            }

            $rolePermission = RolePermission::query()
                ->where('role', $user->role->value)
                ->where('permission_id', $perm->id)
                ->first();

            return (bool) ($rolePermission?->allowed ?? false);
        });
    }

    public function canAccessHouse(User $user, int $houseId): bool
    {
        if ($user->trashed() || ! $user->is_active) {
            return false;
        }

        if ($user->role->isWebRole()) {
            return true;
        }

        return $user->houses()
            ->where('houses.id', $houseId)
            ->where('houses.is_active', true)
            ->exists();
    }

    /**
     * @return array<int, int>
     */
    public function accessibleHouseIds(User $user): array
    {
        if ($user->role->isWebRole()) {
            return House::query()->where('is_active', true)->pluck('id')->all();
        }

        return $user->houses()->where('houses.is_active', true)->pluck('houses.id')->all();
    }

    /**
     * @return array<string, bool>
     */
    public function permissionsMapForUser(User $user, ?int $houseId = null): array
    {
        $map = [];
        foreach (PermissionKey::cases() as $key) {
            $map[$key->value] = $this->hasPermission($user, $key, $houseId);
        }

        return $map;
    }

    public function invalidateRbacCache(): void
    {
        $this->cache->invalidate('rbac');
    }
}
