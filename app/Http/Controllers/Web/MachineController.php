<?php

namespace App\Http\Controllers\Web;

use App\Enums\PermissionKey;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\House;
use App\Models\Machine;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PermissionService;
use App\Services\Cache\StockDeskCacheService;
use App\Support\SqlSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MachineController extends Controller
{
    public function index(Request $request, PermissionService $permissions): Response
    {
        $search = trim((string) $request->query('search', ''));
        $houseId = $request->query('house_id') ?: $request->session()->get('selected_house_id');
        $status = $request->query('status');
        $selectedHouseId = $request->session()->get('selected_house_id');
        $houseInt = $selectedHouseId ? (int) $selectedHouseId : null;

        $machines = Machine::query()
            ->with(['house:id,name', 'department:id,name'])
            ->withCount(['cuttingTasks as pending_tasks_count' => fn ($q) => $q->whereIn('status', ['pending', 'in_progress'])])
            ->when($houseId, fn ($q) => $q->where('house_id', $houseId))
            ->when($search !== '', fn ($q) => $q->where(function ($sub) use ($search) {
                SqlSearch::applyLike($sub, 'name', $search);
                SqlSearch::applyOrLike($sub, 'code', $search);
            }))
            ->when($status === 'deleted', fn ($q) => $q->onlyTrashed())
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('name')
            ->get()
            ->map(fn (Machine $m) => [
                'id' => $m->id,
                'name' => $m->name,
                'code' => $m->code,
                'house_id' => $m->house_id,
                'house_name' => $m->house?->name,
                'department_id' => $m->department_id,
                'department_name' => $m->department?->name ?? 'All',
                'pending_tasks_count' => $m->pending_tasks_count,
                'is_active' => $m->is_active,
                'is_deleted' => $m->trashed(),
            ]);

        return Inertia::render('Masters/Machines', [
            'machines' => $machines,
            'deletedCount' => Machine::onlyTrashed()->count(),
            'houses' => House::query()->where('is_active', true)->orderBy('id')->get(['id', 'name']),
            'departments' => Department::query()->where('is_active', true)->orderBy('id')->get(['id', 'name']),
            'filters' => [
                'search' => $search,
                'house_id' => $houseId ? (int) $houseId : null,
                'status' => $status,
            ],
            'canManage' => $permissions->hasEffectivePermission($request->user(), PermissionKey::ManageMachines, $houseInt),
        ]);
    }

    public function store(Request $request, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:48', 'unique:machines,code'],
            'house_id' => ['required', 'integer', Rule::exists('houses', 'id')->whereNull('deleted_at')->where('is_active', true)],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->whereNull('deleted_at')->where('is_active', true)],
            'is_active' => ['boolean'],
        ]);

        $machine = Machine::query()->create([
            'name' => trim($validated['name']),
            'code' => strtoupper(trim($validated['code'])),
            'house_id' => (int) $validated['house_id'],
            'department_id' => $validated['department_id'] ?? null,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        $cache->invalidate('masters');
        $audit->log($request->user(), 'created_machine', 'machine', $machine->id, $machine->code, "{$request->user()->name} added machine {$machine->name}");

        return $this->backWithSuccess('machines.created', ['name' => $machine->name]);
    }

    public function update(Request $request, Machine $machine, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:48', Rule::unique('machines', 'code')->ignore($machine->id)],
            'house_id' => ['required', 'integer', Rule::exists('houses', 'id')->whereNull('deleted_at')],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->whereNull('deleted_at')],
            'is_active' => ['boolean'],
        ]);

        $before = ['name' => $machine->name, 'code' => $machine->code, 'is_active' => $machine->is_active];
        $machine->update([
            'name' => trim($validated['name']),
            'code' => strtoupper(trim($validated['code'])),
            'house_id' => (int) $validated['house_id'],
            'department_id' => $validated['department_id'] ?? null,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        $cache->invalidate('masters');
        $audit->log($request->user(), 'updated_machine', 'machine', $machine->id, $machine->code, "{$request->user()->name} updated machine {$machine->name}", $before, ['name' => $machine->name, 'is_active' => $machine->is_active]);

        return $this->backWithSuccess('machines.updated', ['name' => $machine->name]);
    }

    public function toggleStatus(Request $request, Machine $machine, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        $next = ! $machine->is_active;
        $machine->update(['is_active' => $next]);
        $cache->invalidate('masters');
        $audit->log($request->user(), $next ? 'activated_machine' : 'deactivated_machine', 'machine', $machine->id, $machine->code, "{$request->user()->name} ".($next ? 'activated' : 'deactivated')." machine {$machine->name}");

        return $this->backWithSuccess('machines.toggled', ['name' => $machine->name, 'verb' => $next ? 'activated' : 'deactivated']);
    }

    public function destroy(Request $request, Machine $machine, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        $machine->delete();
        $cache->invalidate('masters');
        $audit->log($request->user(), 'deleted_machine', 'machine', $machine->id, $machine->code, "{$request->user()->name} deleted machine {$machine->name}");

        return $this->backWithSuccess('machines.soft_deleted', ['name' => $machine->name]);
    }

    public function restore(Request $request, Machine $machine, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        if (! $machine->trashed()) {
            return $this->backWithSuccess('machines.already_active', ['name' => $machine->name]);
        }

        $machine->restore();
        $cache->invalidate('masters');
        $audit->log($request->user(), 'restored_machine', 'machine', $machine->id, $machine->code, "{$request->user()->name} restored machine {$machine->name}");

        return $this->backWithSuccess('machines.restored', ['name' => $machine->name]);
    }
}
