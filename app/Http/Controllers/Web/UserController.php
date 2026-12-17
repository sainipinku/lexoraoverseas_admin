<?php

namespace App\Http\Controllers\Web;

use App\Enums\PermissionKey;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\House;
use App\Models\User;
use App\Rules\PhoneNumber;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PermissionService;
use App\Support\SqlSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request, PermissionService $permissions): Response
    {
        $search = trim((string) $request->query('search', ''));
        $role = $request->query('role');
        $departmentId = $request->query('department_id');
        $status = $request->query('status');
        $selectedHouseId = $request->session()->get('selected_house_id');
        $houseInt = $selectedHouseId ? (int) $selectedHouseId : null;

        $users = User::query()
            ->with(['department:id,name', 'houses:id,name'])
            ->when($search !== '', fn ($q) => $q->where(function ($sub) use ($search) {
                SqlSearch::applyLike($sub, 'name', $search);
                SqlSearch::applyOrLike($sub, 'login_id', $search);
            }))
            ->when($role, fn ($q) => $q->where('role', $role))
            ->when($departmentId, fn ($q) => $q->where('department_id', $departmentId))
            ->when($status === 'deleted', fn ($q) => $q->onlyTrashed())
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'login_id' => $u->login_id,
                'phone' => $u->phone,
                'role' => $u->role->value,
                'role_label' => $u->role->label(),
                'platform_label' => $u->platform->label(),
                'department_name' => $u->department?->name ?? 'All',
                'houses_label' => $u->role->isWebRole()
                    ? 'All houses'
                    : ($u->houses->isEmpty() ? 'None' : $u->houses->pluck('name')->join(', ')),
                'is_active' => $u->is_active,
                'is_deleted' => $u->trashed(),
            ]);

        return Inertia::render('Admin/Users', [
            'users' => $users,
            'filters' => [
                'search' => $search,
                'role' => $role,
                'department_id' => $departmentId ? (int) $departmentId : null,
                'status' => $status,
            ],
            'departments' => Department::query()->orderBy('id')->get(['id', 'name']),
            'roles' => array_map(fn (UserRole $r) => ['value' => $r->value, 'label' => $r->label()], UserRole::cases()),
            'canManage' => $permissions->hasEffectivePermission($request->user(), PermissionKey::ManageUsers, $houseInt),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Admin/EditUser', [
            'editUser' => null,
            'departments' => Department::query()->where('is_active', true)->orderBy('id')->get(['id', 'name', 'code']),
            'houses' => House::query()->where('is_active', true)->orderBy('id')->get(['id', 'name', 'code']),
        ]);
    }

    public function edit(Request $request, User $user): Response
    {
        $this->assertCanMutateTargetUser($request, $user);
        $user->load('houses:id,name');

        return Inertia::render('Admin/EditUser', [
            'editUser' => [
                'id' => $user->id,
                'name' => $user->name,
                'phone' => $user->phone,
                'email' => $user->email,
                'login_id' => $user->login_id,
                'role' => $user->role->value,
                'department_id' => $user->department_id,
                'house_ids' => $user->houses->pluck('id')->values()->all(),
                'is_active' => $user->is_active,
            ],
            'departments' => Department::query()
                ->where(function ($q) use ($user): void {
                    $q->where('is_active', true);
                    if ($user->department_id) {
                        $q->orWhere('id', $user->department_id);
                    }
                })
                ->orderBy('id')
                ->get(['id', 'name', 'code']),
            'houses' => House::query()->where('is_active', true)->orderBy('id')->get(['id', 'name', 'code']),
        ]);
    }

    public function store(Request $request, AuditLogger $audit, PermissionService $permissions): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', new PhoneNumber()],
            'email' => ['nullable', 'email', 'unique:users,email'],
            'login_id' => ['required', 'string', 'max:64', 'unique:users,login_id'],
            'password' => ['required', 'string', Password::min(8)],
            'role' => ['required', Rule::enum(UserRole::class)],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->whereNull('deleted_at')->where('is_active', true)],
            'house_ids' => ['array'],
            'house_ids.*' => ['integer', Rule::exists('houses', 'id')->whereNull('deleted_at')->where('is_active', true)],
            'is_active' => ['boolean'],
        ]);

        $role = UserRole::from($validated['role']);
        if ($role === UserRole::SuperAdmin && ! $request->user()->isSuperAdmin()) {
            abort(403, 'Only SuperAdmin can create SuperAdmin accounts.');
        }

        $user = User::query()->create([
            'name' => $validated['name'],
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'login_id' => trim($validated['login_id']),
            'password' => Hash::make($validated['password']),
            'role' => $role,
            'platform' => $role->defaultPlatform(),
            'department_id' => $role->isTeamLeader() ? ($validated['department_id'] ?? null) : null,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        $user->houses()->sync($validated['house_ids'] ?? []);
        $permissions->invalidateRbacCache();

        if (! $user->is_active) {
            $this->revokeActiveSessionsAndTokens($user);
        }

        $audit->log(
            actor: $request->user(),
            action: 'created_user',
            recordType: 'user',
            recordId: $user->id,
            recordLabel: $user->login_id,
            summary: sprintf('%s created user %s (%s)', $request->user()->name, $user->name, $role->label()),
            afterValues: ['role' => $role->value, 'platform' => $user->platform->value],
        );

        return $this->routeWithSuccess('people.users.index', [], 'users.created', ['name' => $user->name]);
    }

    public function update(Request $request, User $user, AuditLogger $audit, PermissionService $permissions): RedirectResponse
    {
        $this->assertCanMutateTargetUser($request, $user);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', new PhoneNumber()],
            'email' => ['nullable', 'email', Rule::unique('users', 'email')->ignore($user->id)],
            'login_id' => ['required', 'string', 'max:64', Rule::unique('users', 'login_id')->ignore($user->id)],
            'role' => ['required', Rule::enum(UserRole::class)],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->whereNull('deleted_at')->where('is_active', true)],
            'house_ids' => ['array'],
            'house_ids.*' => ['integer', Rule::exists('houses', 'id')->whereNull('deleted_at')->where('is_active', true)],
            'is_active' => ['boolean'],
        ]);

        $before = ['role' => $user->role->value, 'is_active' => $user->is_active];
        $role = UserRole::from($validated['role']);
        if ($role === UserRole::SuperAdmin && ! $request->user()->isSuperAdmin()) {
            abort(403, 'Only SuperAdmin can assign the SuperAdmin role.');
        }
        $nextActive = (bool) ($validated['is_active'] ?? true);

        if ($this->isSelf($request, $user) && ! $nextActive) {
            return $this->backWithError('users.cannot_deactivate_self');
        }

        $user->update([
            'name' => $validated['name'],
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'login_id' => trim($validated['login_id']),
            'role' => $role,
            'platform' => $role->defaultPlatform(),
            'department_id' => $role->isTeamLeader() ? ($validated['department_id'] ?? null) : null,
            'is_active' => $nextActive,
        ]);

        $user->houses()->sync($validated['house_ids'] ?? []);
        $permissions->invalidateRbacCache();

        if (! $user->is_active) {
            $this->revokeActiveSessionsAndTokens($user);
        }

        $audit->log(
            actor: $request->user(),
            action: 'updated_user',
            recordType: 'user',
            recordId: $user->id,
            recordLabel: $user->login_id,
            summary: sprintf('%s updated user %s', $request->user()->name, $user->name),
            beforeValues: $before,
            afterValues: ['role' => $role->value, 'is_active' => $user->is_active],
        );

        return $this->routeWithSuccess('people.users.index', [], 'users.updated', ['name' => $user->name]);
    }

    public function toggleStatus(Request $request, User $user, AuditLogger $audit, PermissionService $permissions): RedirectResponse
    {
        $this->assertCanMutateTargetUser($request, $user);

        $validated = $request->validate([
            'is_active' => ['nullable', 'boolean'],
        ]);

        $nextActive = array_key_exists('is_active', $validated) && $validated['is_active'] !== null
            ? (bool) $validated['is_active']
            : ! $user->is_active;

        if ($this->isSelf($request, $user) && ! $nextActive) {
            return $this->backWithError('users.cannot_deactivate_self');
        }

        $before = ['is_active' => $user->is_active];

        DB::transaction(function () use ($user, $nextActive, $before, $request, $audit, $permissions): void {
            $user->update(['is_active' => $nextActive]);

            if (! $nextActive) {
                $this->revokeActiveSessionsAndTokens($user);
            }

            $permissions->invalidateRbacCache();

            $audit->log(
                actor: $request->user(),
                action: $nextActive ? 'activated_user' : 'deactivated_user',
                recordType: 'user',
                recordId: $user->id,
                recordLabel: $user->login_id,
                summary: sprintf('%s %s user %s', $request->user()->name, $nextActive ? 'activated' : 'deactivated', $user->name),
                beforeValues: $before,
                afterValues: ['is_active' => $nextActive],
            );
        });

        $verb = $nextActive ? 'activated' : 'deactivated';

        return $this->backWithSuccess('users.toggled', ['name' => $user->name, 'verb' => $verb]);
    }

    public function destroy(Request $request, User $user, AuditLogger $audit, PermissionService $permissions): RedirectResponse
    {
        $this->assertCanMutateTargetUser($request, $user);

        if ($this->isSelf($request, $user)) {
            return $this->backWithError('users.cannot_delete_self');
        }

        DB::transaction(function () use ($user, $request, $audit, $permissions): void {
            $before = ['is_active' => $user->is_active, 'deleted_at' => null];
            $this->revokeActiveSessionsAndTokens($user);
            $user->delete();
            $permissions->invalidateRbacCache();

            $audit->log(
                actor: $request->user(),
                action: 'deleted_user',
                recordType: 'user',
                recordId: $user->id,
                recordLabel: $user->login_id,
                summary: sprintf('%s soft-deleted user %s', $request->user()->name, $user->name),
                beforeValues: $before,
                afterValues: ['deleted_at' => $user->deleted_at?->toIso8601String()],
            );
        });

        return $this->backWithSuccess('users.soft_deleted', ['name' => $user->name]);
    }

    public function restore(Request $request, User $user, AuditLogger $audit, PermissionService $permissions): RedirectResponse
    {
        $this->assertCanMutateTargetUser($request, $user);

        if (! $user->trashed()) {
            return $this->backWithSuccess('users.already_active', ['name' => $user->name]);
        }

        DB::transaction(function () use ($user, $request, $audit, $permissions): void {
            $deletedAt = $user->deleted_at?->toIso8601String();
            $user->restore();
            $permissions->invalidateRbacCache();

            $audit->log(
                actor: $request->user(),
                action: 'restored_user',
                recordType: 'user',
                recordId: $user->id,
                recordLabel: $user->login_id,
                summary: sprintf('%s restored user %s', $request->user()->name, $user->name),
                beforeValues: ['deleted_at' => $deletedAt],
                afterValues: ['deleted_at' => null, 'is_active' => $user->is_active],
            );
        });

        return $this->backWithSuccess('users.restored', ['name' => $user->name]);
    }

    public function resetPassword(Request $request, User $user, AuditLogger $audit): RedirectResponse
    {
        $this->assertCanMutateTargetUser($request, $user);

        $validated = $request->validate([
            'password' => ['required', 'string', Password::min(8)],
        ]);

        $user->update(['password' => Hash::make($validated['password'])]);
        $this->revokeActiveSessionsAndTokens($user);

        $audit->log(
            actor: $request->user(),
            action: 'reset_user_password',
            recordType: 'user',
            recordId: $user->id,
            recordLabel: $user->login_id,
            summary: sprintf('%s reset password for %s', $request->user()->name, $user->name),
        );

        return $this->backWithSuccess('users.password_reset', ['name' => $user->name]);
    }

    private function assertCanMutateTargetUser(Request $request, User $targetUser): void
    {
        if ($targetUser->isSuperAdmin() && ! $request->user()?->isSuperAdmin()) {
            abort(403, 'Only SuperAdmin can modify SuperAdmin accounts.');
        }
    }

    private function isSelf(Request $request, User $targetUser): bool
    {
        return (int) $request->user()?->id === (int) $targetUser->id;
    }

    private function revokeActiveSessionsAndTokens(User $user): void
    {
        $user->tokens()->delete();
        DB::table('sessions')->where('user_id', $user->id)->delete();
    }
}
