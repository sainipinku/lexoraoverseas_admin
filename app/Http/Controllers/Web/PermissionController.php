<?php

namespace App\Http\Controllers\Web;

use App\Enums\PermissionKey;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\House;
use App\Models\HousePermissionOverride;
use App\Models\Permission;
use App\Models\RolePermission;
use App\Models\User;
use App\Models\UserPermissionOverride;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PermissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PermissionController extends Controller
{
    public function index(): Response
    {
        $permissionModels = Permission::query()->orderBy('sort_order')->get();
        $permissions = $permissionModels
            ->map(fn (Permission $p) => [
                'id' => $p->id,
                'key' => $p->key,
                'label' => $p->label,
                'description' => $p->description,
                'section' => PermissionKey::tryFrom($p->key)?->section() ?? 'GENERAL',
                'is_locked_for_non_super_admin' => $p->is_locked_for_non_super_admin,
                'sort_order' => $p->sort_order,
            ])
            ->values();
        $roles = array_map(fn (UserRole $r) => ['key' => $r->value, 'label' => $r->label()], UserRole::cases());

        $roleMatrix = [];
        foreach (UserRole::cases() as $role) {
            $roleMatrix[$role->value] = [];
            foreach ($permissionModels as $perm) {
                $roleMatrix[$role->value][$perm->id] = false;
            }
        }
        foreach (RolePermission::query()->get() as $rp) {
            $roleMatrix[$rp->role->value][$rp->permission_id] = (bool) $rp->allowed;
        }

        $userOverrides = [];
        foreach (UserPermissionOverride::query()->get() as $uo) {
            $userOverrides[$uo->user_id][$uo->permission_id] = (bool) $uo->allowed;
        }

        $houseOverrides = [];
        foreach (HousePermissionOverride::query()->get() as $ho) {
            $houseOverrides[$ho->house_id][$ho->role->value][$ho->permission_id] = (bool) $ho->allowed;
        }

        return Inertia::render('Admin/RolesPermissions', [
            'permissions' => $permissions,
            'roles' => $roles,
            'roleMatrix' => $roleMatrix,
            'users' => User::query()->orderBy('name')->get(['id', 'name', 'role', 'login_id'])
                ->map(fn (User $u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'login_id' => $u->login_id,
                    'role' => $u->role->value,
                    'role_label' => $u->role->label(),
                ]),
            'houses' => House::query()->orderBy('id')->get(['id', 'name', 'code']),
            'userOverrides' => $userOverrides,
            'houseOverrides' => $houseOverrides,
        ]);
    }

    public function updateRoleMatrix(Request $request, AuditLogger $audit, PermissionService $service): RedirectResponse
    {
        $validated = $request->validate([
            'updates' => ['required', 'array'],
            'updates.*.role' => ['required', 'string'],
            'updates.*.permission_id' => ['required', 'integer', 'exists:permissions,id'],
            'updates.*.allowed' => ['required', 'boolean'],
        ]);

        $lockedPermissionIds = Permission::query()->where('is_locked_for_non_super_admin', true)->pluck('id')->all();

        foreach ($validated['updates'] as $row) {
            $role = UserRole::from($row['role']);
            $permissionId = (int) $row['permission_id'];
            $allowed = (bool) $row['allowed'];

            if ($role !== UserRole::SuperAdmin && in_array($permissionId, $lockedPermissionIds, true)) {
                $allowed = false;
            }
            if ($role === UserRole::SuperAdmin) {
                $allowed = true;
            }

            RolePermission::query()->updateOrCreate(
                ['role' => $role->value, 'permission_id' => $permissionId],
                ['allowed' => $allowed]
            );
        }

        $service->invalidateRbacCache();
        $audit->log(
            actor: $request->user(),
            action: 'updated_permissions',
            recordType: 'permission_matrix',
            recordId: null,
            recordLabel: 'Role Matrix',
            summary: sprintf('%s updated role permissions matrix', $request->user()->name),
        );

        return $this->backWithSuccess('permissions.role_matrix_saved');
    }

    public function updateUserOverrides(Request $request, AuditLogger $audit, PermissionService $service): RedirectResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'overrides' => ['required', 'array'],
            'overrides.*.permission_id' => ['required', 'integer', 'exists:permissions,id'],
            'overrides.*.allowed' => ['nullable', 'boolean'],
        ]);

        $targetUser = User::query()->findOrFail($validated['user_id']);
        $lockedIds = Permission::query()->where('is_locked_for_non_super_admin', true)->pluck('id')->all();

        foreach ($validated['overrides'] as $row) {
            $permId = (int) $row['permission_id'];
            if (! $targetUser->isSuperAdmin() && in_array($permId, $lockedIds, true)) {
                continue;
            }

            if ($row['allowed'] === null) {
                UserPermissionOverride::query()->where('user_id', $targetUser->id)->where('permission_id', $permId)->delete();
            } else {
                UserPermissionOverride::query()->updateOrCreate(
                    ['user_id' => $targetUser->id, 'permission_id' => $permId],
                    ['allowed' => (bool) $row['allowed']]
                );
            }
        }

        $service->invalidateRbacCache();
        $audit->log(
            actor: $request->user(),
            action: 'updated_user_permissions',
            recordType: 'user',
            recordId: $targetUser->id,
            recordLabel: $targetUser->login_id,
            summary: sprintf('%s updated permission overrides for %s', $request->user()->name, $targetUser->name),
        );

        return $this->backWithSuccess('permissions.user_updated', ['name' => $targetUser->name]);
    }

    public function updateHouseOverrides(Request $request, AuditLogger $audit, PermissionService $service): RedirectResponse
    {
        $validated = $request->validate([
            'house_id' => ['required', 'integer', 'exists:houses,id'],
            'overrides' => ['required', 'array'],
            'overrides.*.role' => ['required', 'string'],
            'overrides.*.permission_id' => ['required', 'integer', 'exists:permissions,id'],
            'overrides.*.allowed' => ['nullable', 'boolean'],
        ]);

        $house = House::query()->findOrFail($validated['house_id']);
        $lockedIds = Permission::query()->where('is_locked_for_non_super_admin', true)->pluck('id')->all();

        foreach ($validated['overrides'] as $row) {
            $role = UserRole::from($row['role']);
            $permId = (int) $row['permission_id'];
            if ($role !== UserRole::SuperAdmin && in_array($permId, $lockedIds, true)) {
                continue;
            }

            if ($row['allowed'] === null) {
                HousePermissionOverride::query()
                    ->where('house_id', $house->id)
                    ->where('role', $role->value)
                    ->where('permission_id', $permId)
                    ->delete();
            } else {
                HousePermissionOverride::query()->updateOrCreate(
                    ['house_id' => $house->id, 'role' => $role->value, 'permission_id' => $permId],
                    ['allowed' => (bool) $row['allowed']]
                );
            }
        }

        $service->invalidateRbacCache();
        $audit->log(
            actor: $request->user(),
            action: 'updated_house_permissions',
            recordType: 'house',
            recordId: $house->id,
            recordLabel: $house->code,
            summary: sprintf('%s updated permission overrides for %s', $request->user()->name, $house->name),
        );

        return $this->backWithSuccess('permissions.house_updated', ['name' => $house->name]);
    }
}
