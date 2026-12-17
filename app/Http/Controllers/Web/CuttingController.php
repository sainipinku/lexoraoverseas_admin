<?php

namespace App\Http\Controllers\Web;

use App\Enums\CuttingTaskStatus;
use App\Enums\PermissionKey;
use App\Http\Controllers\Controller;
use App\Models\CuttingTask;
use App\Models\Department;
use App\Models\House;
use App\Models\Machine;
use App\Models\Product;
use App\Models\User;
use App\Services\Auth\PermissionService;
use App\Services\Inventory\CuttingTaskService;
use App\Services\Masters\ProductHierarchyValidator;
use App\Support\SqlSearch;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class CuttingController extends Controller
{
    public function index(Request $request, PermissionService $permissions): Response
    {
        $user = $request->user();
        $tab = (string) $request->query('tab', 'pending');
        $houseId = $request->query('house_id') ?: $request->session()->get('selected_house_id');
        $machineId = $request->query('machine_id');
        $departmentId = $request->query('department_id');
        $search = trim((string) $request->query('search', ''));
        $houseInt = $houseId ? (int) $houseId : null;

        $baseCountQuery = CuttingTask::query()
            ->when($houseId, fn ($q) => $q->where('house_id', $houseId))
            ->when($departmentId, fn ($q) => $q->where('department_id', $departmentId))
            ->when($machineId, fn ($q) => $q->where('machine_id', $machineId));

        $counts = [
            'pending' => (clone $baseCountQuery)->whereIn('status', [CuttingTaskStatus::Pending->value, CuttingTaskStatus::InProgress->value])->count(),
            'completed' => (clone $baseCountQuery)->where('status', CuttingTaskStatus::Completed->value)->count(),
            'all' => (clone $baseCountQuery)->count(),
        ];

        $tasks = CuttingTask::query()
            ->with([
                'house:id,name',
                'department:id,name',
                'machine:id,name,code',
                'assignee:id,name',
                'inputProduct:id,name,code',
                'inputVariant:id,name',
                'inputColour:id,name',
                'outputProduct:id,name,code',
                'outputVariant:id,name',
                'outputColour:id,name',
            ])
            ->when($houseId, fn ($q) => $q->where('house_id', $houseId))
            ->when($departmentId, fn ($q) => $q->where('department_id', $departmentId))
            ->when($machineId, fn ($q) => $q->where('machine_id', $machineId))
            ->when($tab === 'pending', fn ($q) => $q->whereIn('status', [CuttingTaskStatus::Pending->value, CuttingTaskStatus::InProgress->value]))
            ->when($tab === 'completed', fn ($q) => $q->where('status', CuttingTaskStatus::Completed->value))
            ->when($search !== '', fn ($q) => SqlSearch::applyLike($q, 'task_number', $search))
            ->latest('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (CuttingTask $t) => [
                'id' => $t->id,
                'task_number' => $t->task_number,
                'qr_payload' => $t->qr_payload,
                'house_id' => $t->house_id,
                'house_name' => $t->house?->name,
                'department_name' => $t->department?->name ?? 'Bottom Floor',
                'location_name' => $t->location_name,
                'machine_id' => $t->machine_id,
                'machine_name' => $t->machine?->name,
                'machine_code' => $t->machine?->code,
                'assignee_name' => $t->assignee?->name ?? 'Unassigned',
                'input_label' => sprintf('%s · %s · %s', $t->inputProduct?->name, $t->inputVariant?->name, $t->inputColour?->name),
                'output_label' => sprintf('%s · %s · %s', $t->outputProduct?->name, $t->outputVariant?->name, $t->outputColour?->name),
                'issued_qty' => $t->issued_qty,
                'issued_weight' => round((float) $t->issued_weight, 3),
                'consumed_qty' => $t->consumed_qty,
                'consumed_weight' => round((float) $t->consumed_weight, 3),
                'output_qty' => $t->output_qty,
                'output_weight' => round((float) $t->output_weight, 3),
                'balance_qty' => $t->balance_qty,
                'balance_weight' => round((float) $t->balance_weight, 3),
                'wastage_weight' => round((float) $t->wastage_weight, 3),
                'wastage_percent' => round((float) $t->wastage_percent, 2),
                'status' => $t->status->value,
                'status_label' => $t->status->label(),
                'transferred_to_house_work' => $t->transferred_to_house_work,
                'started_at_label' => $t->started_at?->format('d M Y, g:i A'),
                'completed_at_label' => $t->completed_at?->format('d M Y, g:i A'),
                'notes' => $t->notes,
            ]);

        return Inertia::render('Stock/CuttingTasks', [
            'tasks' => $tasks,
            'counts' => $counts,
            'filters' => [
                'tab' => $tab,
                'house_id' => $houseId ? (int) $houseId : null,
                'department_id' => $departmentId ? (int) $departmentId : null,
                'machine_id' => $machineId ? (int) $machineId : null,
                'search' => $search,
            ],
            'formOptions' => [
                'houses' => House::query()->where('is_active', true)->orderBy('id')->get(['id', 'name']),
                'departments' => Department::query()->where('is_active', true)->orderBy('id')->get(['id', 'name']),
                'machines' => Machine::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code', 'house_id', 'department_id']),
                'operators' => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'role']),
                'products' => Product::query()
                    ->where('is_active', true)
                    ->with([
                        'variants' => fn ($vq) => $vq->where('is_active', true)
                            ->orderBy('name')
                            ->with(['colours' => fn ($cq) => $cq->where('is_active', true)->orderBy('name')]),
                    ])
                    ->orderBy('name')
                    ->get(['id', 'name', 'code', 'product_stage']),
            ],
            'canManage' => $permissions->hasEffectivePermission($user, PermissionKey::ManageCuttingTasks, $houseInt),
            'canTransferHouseWork' => $permissions->hasEffectivePermission($user, PermissionKey::TransferHouseWork, $houseInt),
        ]);
    }

    public function store(
        Request $request,
        CuttingTaskService $service,
        ProductHierarchyValidator $hierarchy,
        PermissionService $permissions,
    ): RedirectResponse {
        $validated = $request->validate([
            'house_id' => ['required', 'integer', Rule::exists('houses', 'id')->whereNull('deleted_at')->where('is_active', true)],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->whereNull('deleted_at')],
            'location_name' => ['nullable', 'string', 'max:64'],
            'machine_id' => ['required', 'integer', Rule::exists('machines', 'id')->whereNull('deleted_at')],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'input_product_id' => ['required', 'integer', 'exists:products,id'],
            'input_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'input_colour_id' => ['required', 'integer', 'exists:product_variant_colours,id'],
            'output_product_id' => ['required', 'integer', 'exists:products,id'],
            'output_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'output_colour_id' => ['required', 'integer', 'exists:product_variant_colours,id'],
            'issued_qty' => ['nullable', 'integer', 'min:0'],
            'issued_weight' => ['required', 'numeric', 'gt:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if (! $permissions->hasPermission($request->user(), PermissionKey::ManageCuttingTasks, (int) $validated['house_id'])) {
            abort(403, 'Permission denied.');
        }

        if ($inErrors = $hierarchy->validate((int) $validated['input_product_id'], (int) $validated['input_variant_id'], (int) $validated['input_colour_id'])) {
            return back()->withErrors($inErrors);
        }

        if ($outErrors = $hierarchy->validate((int) $validated['output_product_id'], (int) $validated['output_variant_id'], (int) $validated['output_colour_id'])) {
            return back()->withErrors($outErrors);
        }

        try {
            $task = $service->assign($validated, $request->user());
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            return $this->backWithError($e->getMessage(), [], 'issued_weight');
        }

        return $this->backWithSuccess('cutting.assigned', [
            'task' => $task->task_number,
            'machine' => $task->machine?->name ?? 'Machine',
        ]);
    }

    public function complete(
        Request $request,
        CuttingTask $cuttingTask,
        CuttingTaskService $service,
        PermissionService $permissions,
    ): RedirectResponse {
        $validated = $request->validate([
            'consumed_qty' => ['nullable', 'integer', 'min:0'],
            'consumed_weight' => ['required', 'numeric', 'gt:0'],
            'output_qty' => ['nullable', 'integer', 'min:0'],
            'output_weight' => ['required', 'numeric', 'min:0'],
            'auto_transfer_to_house_work' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if (! $permissions->hasPermission($request->user(), PermissionKey::ManageCuttingTasks, $cuttingTask->house_id)) {
            abort(403, 'Permission denied.');
        }

        if (! empty($validated['auto_transfer_to_house_work'])
            && ! $permissions->hasPermission($request->user(), PermissionKey::TransferHouseWork, $cuttingTask->house_id)
        ) {
            abort(403, 'Permission denied.');
        }

        try {
            $completed = $service->complete($cuttingTask, $validated, $request->user());
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            return $this->backWithError($e->getMessage(), [], 'consumed_weight');
        }

        return $this->backWithSuccess('cutting.completed', [
            'task' => $completed->task_number,
            'output' => number_format((float) $completed->output_weight, 3, '.', ''),
            'wastage' => number_format((float) $completed->wastage_weight, 3, '.', ''),
        ]);
    }

    public function transferToHouseWork(
        Request $request,
        CuttingTask $cuttingTask,
        CuttingTaskService $service,
        PermissionService $permissions,
    ): RedirectResponse {
        if (! $permissions->hasPermission($request->user(), PermissionKey::TransferHouseWork, $cuttingTask->house_id)) {
            abort(403, 'Permission denied.');
        }

        try {
            $transferred = $service->transferToHouseWork($cuttingTask, $request->user());
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            return $this->backWithError($e->getMessage());
        }

        return $this->backWithSuccess('cutting.transferred_house_work', [
            'task' => $transferred->task_number,
            'output' => number_format((float) $transferred->output_weight, 3, '.', ''),
        ]);
    }
}
