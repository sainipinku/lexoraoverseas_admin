<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CuttingTaskStatus;
use App\Enums\PermissionKey;
use App\Enums\ReceiptPurpose;
use App\Enums\StockBucket;
use App\Enums\TransferStatus;
use App\Enums\TransferType;
use App\Http\Controllers\Controller;
use App\Models\CuttingTask;
use App\Models\DeliveryPerson;
use App\Models\Department;
use App\Models\Machine;
use App\Models\MixBatch;
use App\Models\Party;
use App\Models\Product;
use App\Models\Receipt;
use App\Models\Slip;
use App\Models\Transfer;
use App\Services\Auth\PermissionService;
use App\Services\Cache\StockDeskCacheService;
use App\Services\Inventory\CuttingTaskService;
use App\Services\Inventory\MixBatchService;
use App\Services\Inventory\ReceiptService;
use App\Services\Inventory\ScanLookupService;
use App\Services\Inventory\TransferService;
use App\Services\Masters\ProductHierarchyValidator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class TlOperationController extends Controller
{
    public function bootstrap(Request $request, PermissionService $permissions, StockDeskCacheService $cache): JsonResponse
    {
        $user = $request->user();
        $houseIds = $permissions->accessibleHouseIds($user);

        $masters = $cache->remember('masters', 'tl_bootstrap_catalog_v3', 300, fn (): array => [
            'products' => Product::query()->with(['variants.colours', 'components'])->where('is_active', true)->orderBy('name')->get()->toArray(),
            'parties' => Party::query()->where('is_active', true)->orderBy('name')->get(['id', 'type', 'name', 'city'])->toArray(),
            'delivery_persons' => DeliveryPerson::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'vehicle_number'])->toArray(),
            'departments' => Department::query()->where('is_active', true)->orderBy('id')->get(['id', 'name', 'code'])->toArray(),
            'machines' => Machine::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code', 'house_id', 'department_id'])->toArray(),
        ]);

        $inboundTransfers = Transfer::query()
            ->with(['fromHouse:id,name', 'fromDepartment:id,name', 'toDepartment:id,name', 'product:id,name', 'variant:id,name', 'colour:id,name'])
            ->whereIn('to_house_id', $houseIds)
            ->where('status', TransferStatus::InTransit->value)
            ->latest('dispatched_at')
            ->get();

        $mixableSlips = Slip::query()
            ->with(['product:id,name', 'variant:id,name', 'colour:id,name'])
            ->whereIn('house_id', $houseIds)
            ->whereRaw('approved_weight > consumed_weight')
            ->orderBy('created_at')
            ->get();

        $cuttingTasks = CuttingTask::query()
            ->with([
                'house:id,name',
                'department:id,name',
                'machine:id,name,code',
                'inputProduct:id,name',
                'inputVariant:id,name',
                'inputColour:id,name',
                'outputProduct:id,name',
                'outputVariant:id,name',
                'outputColour:id,name',
            ])
            ->whereIn('house_id', $houseIds)
            ->latest('id')
            ->limit(30)
            ->get();

        return response()->json([
            'houses' => $user->houses()->where('is_active', true)->get(['houses.id', 'houses.name', 'houses.code']),
            ...$masters,
            'inbound_transfers' => $inboundTransfers,
            'mixable_slips' => $mixableSlips,
            'cutting_tasks' => $cuttingTasks,
            'permissions' => $permissions->effectivePermissionsMapForUser($user),
        ]);
    }

    public function receiptsIndex(Request $request, PermissionService $permissions): JsonResponse
    {
        $user = $request->user();
        if (! $permissions->hasEffectivePermission($user, PermissionKey::WeighReceipts)) {
            return response()->json(['message' => 'Permission denied.'], 403);
        }

        $houseIds = $permissions->accessibleHouseIds($user);

        $receipts = Receipt::query()
            ->with(['house:id,name', 'supplier:id,name', 'slips'])
            ->whereIn('house_id', $houseIds)
            ->latest('received_at')
            ->paginate(20);

        return response()->json($receipts);
    }

    public function receiptsStore(
        Request $request,
        ReceiptService $service,
        PermissionService $permissions,
        ProductHierarchyValidator $hierarchy,
    ): JsonResponse {
        $validated = $request->validate([
            'house_id' => ['required', 'integer', 'exists:houses,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'location_name' => ['nullable', 'string', 'max:120'],
            'receipt_purpose' => ['nullable', Rule::enum(ReceiptPurpose::class)],
            'purchase_reference' => ['nullable', 'string', 'max:80'],
            'purchase_date' => ['nullable', 'date'],
            'is_sample' => ['nullable', 'boolean'],
            'sample_reference' => ['nullable', 'string', 'max:80'],
            'supplier_id' => ['nullable', 'integer', 'exists:parties,id'],
            'client_id' => ['nullable', 'integer', 'exists:parties,id'],
            'delivery_person_id' => ['nullable', 'integer', 'exists:delivery_persons,id'],
            'vehicle_number' => ['nullable', 'string', 'max:48'],
            'received_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['nullable', 'string', 'max:96'],
            'slips' => ['required', 'array', 'min:1'],
            'slips.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'slips.*.product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'slips.*.colour_id' => ['required', 'integer', 'exists:product_variant_colours,id'],
            'slips.*.qty' => ['nullable', 'integer', 'min:0'],
            'slips.*.gross_weight' => ['required', 'numeric', 'gt:0'],
            'slips.*.tare_weight' => ['nullable', 'numeric', 'min:0'],
            'slips.*.notes' => ['nullable', 'string', 'max:500'],
            'slips.*.idempotency_key' => ['nullable', 'string', 'max:96'],
        ]);

        foreach ($validated['slips'] as $index => $slipInput) {
            if ($errors = $hierarchy->validate((int) $slipInput['product_id'], (int) $slipInput['product_variant_id'], (int) $slipInput['colour_id'])) {
                return response()->json([
                    'message' => reset($errors),
                    'errors' => ["slips.{$index}" => array_values($errors)],
                ], 422);
            }
        }

        $user = $request->user();
        $houseId = (int) $validated['house_id'];
        if (! $permissions->hasPermission($user, PermissionKey::WeighReceipts, $houseId)) {
            return response()->json(['message' => 'Permission denied.'], 403);
        }
        if (! $permissions->canAccessHouse($user, $houseId)) {
            return response()->json(['message' => 'You are not assigned to this house.'], 403);
        }

        if (! empty($validated['idempotency_key'])) {
            $existing = Receipt::query()
                ->with('slips')
                ->where('created_by', $user->id)
                ->where('idempotency_key', $validated['idempotency_key'])
                ->first();
            if ($existing) {
                return response()->json(['receipt' => $existing, 'slips' => $existing->slips], 200);
            }
        }

        try {
            $receipt = $service->create($validated, $user, false, $user);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'receipt' => $receipt,
            'slips' => $receipt->slips,
        ], 201);
    }

    public function scanSlip(Request $request, string $slipNumber, PermissionService $permissions): JsonResponse
    {
        $user = $request->user();
        $clean = str_replace('SD-SLIP:', '', ltrim($slipNumber, '#'));
        $houseIds = $permissions->accessibleHouseIds($user);

        $slip = Slip::query()
            ->with(['house:id,name', 'product:id,name,code', 'variant:id,name', 'colour:id,name'])
            ->whereIn('house_id', $houseIds)
            ->where('slip_number', $clean)
            ->firstOrFail();

        if (! $permissions->hasPermission($user, PermissionKey::WeighReceipts, $slip->house_id)) {
            return response()->json(['message' => 'Permission denied.'], 403);
        }

        return response()->json([
            'slip' => $slip,
            'available_approved_weight' => $slip->availableApprovedWeight(),
        ]);
    }

    public function mixBatchesIndex(Request $request, PermissionService $permissions): JsonResponse
    {
        $user = $request->user();
        if (! $permissions->hasEffectivePermission($user, PermissionKey::CreateMixBatches)) {
            return response()->json(['message' => 'Permission denied.'], 403);
        }

        $houseIds = $permissions->accessibleHouseIds($user);

        $batches = MixBatch::query()
            ->with(['house:id,name', 'slips:id,slip_number'])
            ->whereIn('house_id', $houseIds)
            ->latest('mixed_at')
            ->paginate(20);

        return response()->json($batches);
    }

    public function mixBatchesStore(Request $request, MixBatchService $service, PermissionService $permissions): JsonResponse
    {
        $validated = $request->validate([
            'house_id' => ['required', 'integer', 'exists:houses,id'],
            'destination_type' => ['required', 'in:top_floor,house'],
            'destination_house_id' => ['nullable', 'integer', 'exists:houses,id'],
            'target_department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'output_weight' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['nullable', 'string', 'max:96'],
            'slips' => ['required', 'array', 'min:1'],
            'slips.*.slip_id' => ['required', 'integer', 'exists:slips,id'],
            'slips.*.weight_used' => ['required', 'numeric', 'gt:0'],
            'slips.*.qty_used' => ['nullable', 'integer', 'min:0'],
        ]);

        if (! $permissions->hasPermission($request->user(), PermissionKey::CreateMixBatches, (int) $validated['house_id'])) {
            return response()->json(['message' => 'Permission denied.'], 403);
        }

        try {
            $batch = $service->create($validated, $request->user());
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['batch' => $batch], 201);
    }

    public function transfersIndex(Request $request, PermissionService $permissions): JsonResponse
    {
        $user = $request->user();
        if (! $permissions->hasAnyEffectivePermission($user, [PermissionKey::CreateTransfers, PermissionKey::ConfirmTransfers])) {
            return response()->json(['message' => 'Permission denied.'], 403);
        }

        $houseIds = $permissions->accessibleHouseIds($user);

        $transfers = Transfer::query()
            ->with(['fromHouse:id,name', 'toHouse:id,name', 'client:id,name', 'product:id,name'])
            ->where(fn ($q) => $q->whereIn('from_house_id', $houseIds)->orWhereIn('to_house_id', $houseIds))
            ->latest('dispatched_at')
            ->paginate(20);

        return response()->json($transfers);
    }

    public function transfersStore(
        Request $request,
        TransferService $service,
        ProductHierarchyValidator $hierarchy,
        PermissionService $permissions,
    ): JsonResponse {
        $validated = $request->validate([
            'transfer_type' => ['required', Rule::enum(TransferType::class)],
            'from_house_id' => ['required', 'integer', 'exists:houses,id'],
            'from_department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'to_house_id' => ['nullable', 'integer', 'exists:houses,id'],
            'to_department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'from_location' => ['nullable', 'string', 'max:120'],
            'to_location' => ['nullable', 'string', 'max:120'],
            'stock_bucket' => ['nullable', Rule::enum(StockBucket::class)],
            'client_id' => ['nullable', 'integer', 'exists:parties,id'],
            'external_recipient_name' => ['nullable', 'string', 'max:120'],
            'is_sample' => ['nullable', 'boolean'],
            'sample_reference' => ['nullable', 'string', 'max:80'],
            'delivery_person_id' => ['nullable', 'integer', 'exists:delivery_persons,id'],
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'colour_id' => ['required', 'integer', 'exists:product_variant_colours,id'],
            'qty' => ['nullable', 'integer', 'min:0'],
            'weight' => ['required', 'numeric', 'gt:0'],
            'dispatched_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['nullable', 'string', 'max:96'],
        ]);

        if (! $permissions->hasPermission($request->user(), PermissionKey::CreateTransfers, (int) $validated['from_house_id'])) {
            return response()->json(['message' => 'Permission denied.'], 403);
        }

        if ($errors = $hierarchy->validate((int) $validated['product_id'], (int) $validated['product_variant_id'], (int) $validated['colour_id'])) {
            return response()->json(['message' => reset($errors), 'errors' => $errors], 422);
        }

        try {
            $transfer = $service->create($validated, $request->user());
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['transfer' => $transfer], 201);
    }

    public function confirmTransfer(Request $request, Transfer $transfer, TransferService $service, PermissionService $permissions): JsonResponse
    {
        if ($transfer->to_house_id && ! $permissions->hasPermission($request->user(), PermissionKey::ConfirmTransfers, $transfer->to_house_id)) {
            return response()->json(['message' => 'Permission denied.'], 403);
        }

        try {
            $confirmed = $service->confirm($transfer, $request->user());
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['transfer' => $confirmed]);
    }

    public function scanLookup(Request $request, string $code, ScanLookupService $lookup, PermissionService $permissions): JsonResponse
    {
        if (! $permissions->hasEffectivePermission($request->user(), PermissionKey::ScanLookup)) {
            return response()->json(['message' => 'Permission denied.'], 403);
        }

        $result = $lookup->resolve($code, $request->user());

        return response()->json($result, $result['type'] === 'not_found' ? 404 : 200);
    }

    public function cuttingTasksIndex(Request $request, PermissionService $permissions): JsonResponse
    {
        $user = $request->user();
        if (! $permissions->hasAnyEffectivePermission($user, [PermissionKey::SeeCuttingTasks, PermissionKey::ManageCuttingTasks, PermissionKey::TransferHouseWork])) {
            return response()->json(['message' => 'Permission denied.'], 403);
        }

        $houseIds = $permissions->accessibleHouseIds($user);
        $tab = (string) $request->query('tab', '');

        $tasks = CuttingTask::query()
            ->with([
                'house:id,name',
                'department:id,name',
                'machine:id,name,code',
                'inputProduct:id,name,code',
                'inputVariant:id,name',
                'inputColour:id,name',
                'outputProduct:id,name,code',
                'outputVariant:id,name',
                'outputColour:id,name',
            ])
            ->whereIn('house_id', $houseIds)
            ->when($tab === 'pending', fn ($q) => $q->whereIn('status', [CuttingTaskStatus::Pending->value, CuttingTaskStatus::InProgress->value]))
            ->when($tab === 'completed', fn ($q) => $q->where('status', CuttingTaskStatus::Completed->value))
            ->latest('id')
            ->paginate(20);

        return response()->json($tasks);
    }

    public function cuttingTasksStore(
        Request $request,
        CuttingTaskService $service,
        ProductHierarchyValidator $hierarchy,
        PermissionService $permissions,
    ): JsonResponse {
        $validated = $request->validate([
            'house_id' => ['required', 'integer', 'exists:houses,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'location_name' => ['nullable', 'string', 'max:120'],
            'machine_id' => ['required', 'integer', 'exists:machines,id'],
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
            'idempotency_key' => ['nullable', 'string', 'max:96'],
        ]);

        if (! $permissions->hasPermission($request->user(), PermissionKey::ManageCuttingTasks, (int) $validated['house_id'])) {
            return response()->json(['message' => 'Permission denied.'], 403);
        }

        if ($inErrors = $hierarchy->validate((int) $validated['input_product_id'], (int) $validated['input_variant_id'], (int) $validated['input_colour_id'])) {
            return response()->json(['message' => reset($inErrors), 'errors' => $inErrors], 422);
        }
        if ($outErrors = $hierarchy->validate((int) $validated['output_product_id'], (int) $validated['output_variant_id'], (int) $validated['output_colour_id'])) {
            return response()->json(['message' => reset($outErrors), 'errors' => $outErrors], 422);
        }

        try {
            $task = $service->assign($validated, $request->user());
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['cutting_task' => $task], 201);
    }

    public function cuttingTasksComplete(
        Request $request,
        CuttingTask $cuttingTask,
        CuttingTaskService $service,
        PermissionService $permissions,
    ): JsonResponse {
        $validated = $request->validate([
            'consumed_qty' => ['nullable', 'integer', 'min:0'],
            'consumed_weight' => ['required', 'numeric', 'gt:0'],
            'output_qty' => ['nullable', 'integer', 'min:0'],
            'output_weight' => ['required', 'numeric', 'min:0'],
            'auto_transfer_to_house_work' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if (! $permissions->hasPermission($request->user(), PermissionKey::ManageCuttingTasks, $cuttingTask->house_id)) {
            return response()->json(['message' => 'Permission denied.'], 403);
        }

        if (! empty($validated['auto_transfer_to_house_work'])
            && ! $permissions->hasPermission($request->user(), PermissionKey::TransferHouseWork, $cuttingTask->house_id)
        ) {
            return response()->json(['message' => 'Permission denied.'], 403);
        }

        try {
            $completed = $service->complete($cuttingTask, $validated, $request->user());
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['cutting_task' => $completed]);
    }

    public function cuttingTasksTransferHouseWork(
        Request $request,
        CuttingTask $cuttingTask,
        CuttingTaskService $service,
        PermissionService $permissions,
    ): JsonResponse {
        if (! $permissions->hasPermission($request->user(), PermissionKey::TransferHouseWork, $cuttingTask->house_id)) {
            return response()->json(['message' => 'Permission denied.'], 403);
        }

        try {
            $transferred = $service->transferToHouseWork($cuttingTask, $request->user());
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['cutting_task' => $transferred]);
    }
}
