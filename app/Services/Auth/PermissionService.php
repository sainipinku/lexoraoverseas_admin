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

    public function hasEffectivePermission(User $user, PermissionKey|string $permission, ?int $houseId = null): bool
    {
        if ($user->trashed() || ! $user->is_active) {
            return false;
        }

        if ($user->role === UserRole::SuperAdmin) {
            return true;
        }

        if ($houseId !== null) {
            return $this->hasPermission($user, $permission, $houseId);
        }

        $activeHouseIds = $this->activeHouseIds();
        if (empty($activeHouseIds)) {
            return $this->hasPermission($user, $permission, null);
        }

        foreach ($activeHouseIds as $activeHouseId) {
            if ($this->hasPermission($user, $permission, $activeHouseId)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, PermissionKey|string>  $permissions
     */
    public function hasAnyEffectivePermission(User $user, array $permissions, ?int $houseId = null): bool
    {
        foreach ($permissions as $permission) {
            if ($this->hasEffectivePermission($user, $permission, $houseId)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, bool>
     */
    public function effectivePermissionsMapForUser(User $user, ?int $houseId = null): array
    {
        $map = [];
        foreach (PermissionKey::cases() as $key) {
            $map[$key->value] = $this->hasEffectivePermission($user, $key, $houseId);
        }

        return $map;
    }

    /**
     * @param  array<int, PermissionKey|string>  $permissions
     * @return array<int, int>
     */
    public function permittedActiveHouseIds(User $user, array $permissions): array
    {
        $activeHouseIds = $this->activeHouseIds();

        return array_values(array_filter($activeHouseIds, function (int $houseId) use ($user, $permissions): bool {
            foreach ($permissions as $permission) {
                if ($this->hasPermission($user, $permission, $houseId)) {
                    return true;
                }
            }

            return false;
        }));
    }

    public function firstAccessibleWebRoute(User $user, ?int $houseId = null): string
    {
        if ($user->role === UserRole::SuperAdmin) {
            return 'home';
        }

        $candidates = [
            ['approvals.index', [PermissionKey::ApproveSlips, PermissionKey::ApprovePart]],
            ['home', [PermissionKey::SeeHome]],
            ['stock.receipts', [PermissionKey::SeeReceipts, PermissionKey::RecordCheckIn]],
            ['stock.raw', [PermissionKey::SeeRawStock, PermissionKey::ManageRawStock]],
            ['stock.history', [PermissionKey::SeeStockHistory, PermissionKey::PostLedgerCorrection]],
            ['stock.mix-batches', [PermissionKey::SeeMixBatches]],
            ['stock.cutting', [PermissionKey::SeeCuttingTasks, PermissionKey::ManageCuttingTasks, PermissionKey::TransferHouseWork]],
            ['stock.transfers', [PermissionKey::SeeTransfers, PermissionKey::RecordCheckOut, PermissionKey::ConfirmTransfersWeb]],
            ['masters.products.index', [PermissionKey::SeeProducts, PermissionKey::ManageProducts, PermissionKey::ImportExcel]],
            ['masters.parties.index', [PermissionKey::SeeParties, PermissionKey::ManageParties]],
            ['masters.delivery-persons.index', [PermissionKey::SeeDeliveryPersons, PermissionKey::ManageDeliveryPersons]],
            ['masters.machines.index', [PermissionKey::SeeMachines, PermissionKey::ManageMachines]],
            ['people.users.index', [PermissionKey::SeeUsers, PermissionKey::ManageUsers]],
            ['people.houses.index', [PermissionKey::SeeHouses, PermissionKey::ManageHouses]],
            ['people.departments.index', [PermissionKey::SeeDepartments, PermissionKey::ManageDepartments]],
            ['history.index', [PermissionKey::SeeAuditLogs]],
        ];

        foreach ($candidates as [$routeName, $required]) {
            if ($this->hasAnyEffectivePermission($user, $required, $houseId)) {
                return $routeName;
            }
        }

        return 'no-access';
    }

    public function dashboardRouteForUser(User $user, ?int $houseId = null): string
    {
        if ($this->hasEffectivePermission($user, PermissionKey::SeeHome, $houseId)) {
            return 'home';
        }

        return $this->firstAccessibleWebRoute($user, $houseId);
    }

    /**
     * @return array<int, int>
     */
    private function activeHouseIds(): array
    {
        return $this->cache->remember('rbac', 'houses:active_ids', 300, fn () => House::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all());
    }

    public function invalidateRbacCache(): void
    {
        $this->cache->invalidate('rbac');
    }
}
