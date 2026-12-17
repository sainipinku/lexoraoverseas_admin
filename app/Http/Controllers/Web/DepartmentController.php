<?php

namespace App\Http\Controllers\Web;

use App\Enums\PermissionKey;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\House;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PermissionService;
use App\Services\Cache\StockDeskCacheService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DepartmentController extends Controller
{
    public function index(Request $request, PermissionService $permissions): Response
    {
        $status = $request->query('status');
        $selectedHouseId = $request->session()->get('selected_house_id');
        $houseInt = $selectedHouseId ? (int) $selectedHouseId : null;

        $departments = Department::query()
            ->withCount('users as tls_count')
            ->when($status === 'deleted', fn ($q) => $q->onlyTrashed())
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('id')
            ->get()
            ->map(fn (Department $d) => [
                'id' => $d->id,
                'name' => $d->name,
                'code' => $d->code,
                'description' => $d->description,
                'tls_count' => $d->tls_count,
                'is_active' => $d->is_active,
                'is_deleted' => $d->trashed(),
            ]);

        $teamLeaders = User::query()
            ->whereIn('role', ['bottom_tl', 'top_tl', 'mid_tl'])
            ->with(['department:id,name', 'houses:id,name'])
            ->orderBy('name')
            ->get()
            ->map(fn (User $tl) => [
                'id' => $tl->id,
                'name' => $tl->name,
                'login_id' => $tl->login_id,
                'department_id' => $tl->department_id,
                'department_name' => $tl->department?->name ?? 'Unassigned',
                'house_ids' => $tl->houses->pluck('id')->values()->all(),
                'houses_label' => $tl->houses->pluck('name')->join(', ') ?: 'None',
            ]);

        return Inertia::render('Admin/Departments', [
            'departments' => $departments,
            'deletedCount' => Department::onlyTrashed()->count(),
            'activeDepartments' => Department::query()->where('is_active', true)->orderBy('id')->get(['id', 'name']),
            'teamLeaders' => $teamLeaders,
            'houses' => House::query()->where('is_active', true)->orderBy('id')->get(['id', 'name']),
            'filters' => ['status' => $status],
            'canManage' => $permissions->hasEffectivePermission($request->user(), PermissionKey::ManageDepartments, $houseInt),
        ]);
    }

    public function store(Request $request, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:32', 'unique:departments,code'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ]);

        $dept = Department::query()->create([
            'name' => $validated['name'],
            'code' => trim($validated['code']),
            'description' => $validated['description'] ?? null,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);
        $cache->invalidate('rbac');
        $audit->log($request->user(), 'created_department', 'department', $dept->id, $dept->name, "{$request->user()->name} created department {$dept->name}");

        return $this->backWithSuccess('departments.created', ['name' => $dept->name]);
    }

    public function update(Request $request, Department $department, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:32', Rule::unique('departments', 'code')->ignore($department->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ]);

        $wantsInactive = isset($validated['is_active']) && ! (bool) $validated['is_active'];
        if ($wantsInactive && ($guard = $this->assignedTlGuard($department, 'making it inactive'))) {
            return $this->backWithError($guard['key'], $guard['replace'], 'is_active');
        }

        $department->update([
            'name' => $validated['name'],
            'code' => trim($validated['code']),
            'description' => $validated['description'] ?? null,
            'is_active' => (bool) ($validated['is_active'] ?? $department->is_active),
        ]);
        $cache->invalidate('rbac');
        $audit->log($request->user(), 'updated_department', 'department', $department->id, $department->name, "{$request->user()->name} updated department {$department->name}");

        return $this->backWithSuccess('departments.updated', ['name' => $department->name]);
    }

    public function toggleStatus(Request $request, Department $department, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        $validated = $request->validate([
            'is_active' => ['nullable', 'boolean'],
        ]);

        $nextActive = array_key_exists('is_active', $validated) && $validated['is_active'] !== null
            ? (bool) $validated['is_active']
            : ! $department->is_active;

        if (! $nextActive && ($guard = $this->assignedTlGuard($department, 'making it inactive'))) {
            return $this->backWithError($guard['key'], $guard['replace'], 'is_active');
        }

        $before = ['is_active' => $department->is_active];

        DB::transaction(function () use ($department, $nextActive, $before, $request, $audit, $cache): void {
            $department->update(['is_active' => $nextActive]);
            $cache->invalidate('rbac');

            $audit->log(
                actor: $request->user(),
                action: $nextActive ? 'activated_department' : 'deactivated_department',
                recordType: 'department',
                recordId: $department->id,
                recordLabel: $department->code,
                summary: sprintf('%s %s department %s', $request->user()->name, $nextActive ? 'activated' : 'deactivated', $department->name),
                beforeValues: $before,
                afterValues: ['is_active' => $nextActive],
            );
        });

        $verb = $nextActive ? 'activated' : 'deactivated';

        return $this->backWithSuccess('departments.toggled', ['name' => $department->name, 'verb' => $verb]);
    }

    public function destroy(Request $request, Department $department, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        if ($guard = $this->assignedTlGuard($department, 'deleting')) {
            return $this->backWithError($guard['key'], $guard['replace'], 'department');
        }

        DB::transaction(function () use ($department, $request, $audit, $cache): void {
            $before = ['is_active' => $department->is_active, 'deleted_at' => null];
            $department->delete();
            $cache->invalidate('rbac');

            $audit->log(
                actor: $request->user(),
                action: 'deleted_department',
                recordType: 'department',
                recordId: $department->id,
                recordLabel: $department->code,
                summary: sprintf('%s soft-deleted department %s', $request->user()->name, $department->name),
                beforeValues: $before,
                afterValues: ['deleted_at' => $department->deleted_at?->toIso8601String()],
            );
        });

        return $this->backWithSuccess('departments.soft_deleted', ['name' => $department->name]);
    }

    public function restore(Request $request, Department $department, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        if (! $department->trashed()) {
            return $this->routeWithSuccess('people.departments.index', [], 'departments.already_active', ['name' => $department->name]);
        }

        DB::transaction(function () use ($department, $request, $audit, $cache): void {
            $deletedAt = $department->deleted_at?->toIso8601String();
            $department->restore();
            $cache->invalidate('rbac');

            $audit->log(
                actor: $request->user(),
                action: 'restored_department',
                recordType: 'department',
                recordId: $department->id,
                recordLabel: $department->code,
                summary: sprintf('%s restored department %s', $request->user()->name, $department->name),
                beforeValues: ['deleted_at' => $deletedAt],
                afterValues: ['deleted_at' => null, 'is_active' => $department->is_active],
            );
        });

        return $this->routeWithSuccess('people.departments.index', [], 'departments.restored', ['name' => $department->name]);
    }

    public function updateTlLinks(Request $request, User $user, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        if (! $user->role->isTeamLeader()) {
            return $this->backWithError('departments.tl_only_links', [], 'user');
        }

        $validated = $request->validate([
            'department_id' => [
                'required',
                'integer',
                Rule::exists('departments', 'id')->whereNull('deleted_at')->where('is_active', true),
            ],
            'house_ids' => ['array'],
            'house_ids.*' => ['integer', Rule::exists('houses', 'id')->whereNull('deleted_at')->where('is_active', true)],
        ]);

        $user->update(['department_id' => $validated['department_id']]);
        $user->houses()->sync($validated['house_ids'] ?? []);
        $cache->invalidate('rbac');

        $audit->log(
            actor: $request->user(),
            action: 'updated_tl_links',
            recordType: 'user',
            recordId: $user->id,
            recordLabel: $user->login_id,
            summary: sprintf('%s updated department & house links for %s', $request->user()->name, $user->name),
        );

        return $this->backWithSuccess('departments.links_updated', ['name' => $user->name]);
    }

    /**
     * @return ?array{key: string, replace: array<string, mixed>}
     */
    private function assignedTlGuard(Department $department, string $actionLabel): ?array
    {
        $tlCount = $department->users()->count();
        if ($tlCount <= 0) {
            return null;
        }

        return [
            'key' => 'departments.guard_has_tls',
            'replace' => [
                'name' => $department->name,
                'count' => $tlCount,
                'action' => $actionLabel,
            ],
        ];
    }
}
