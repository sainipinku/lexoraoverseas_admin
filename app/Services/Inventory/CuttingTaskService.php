<?php

namespace App\Services\Inventory;

use App\Enums\CuttingTaskStatus;
use App\Enums\DepartmentCode;
use App\Enums\LedgerEntryType;
use App\Enums\StockBucket;
use App\Models\CuttingTask;
use App\Models\Department;
use App\Models\Machine;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PermissionService;
use App\Services\Cache\StockDeskCacheService;
use App\Support\AppMessage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CuttingTaskService
{
    public function __construct(
        private readonly PermissionService $permissions,
        private readonly StockLedgerService $ledger,
        private readonly AuditLogger $audit,
        private readonly StockDeskCacheService $cache,
    ) {}

    public function assign(array $data, User $actor): CuttingTask
    {
        $houseId = (int) $data['house_id'];
        if (! $this->permissions->canAccessHouse($actor, $houseId)) {
            throw new AuthorizationException(AppMessage::get('tl_api.house_forbidden'));
        }

        if (! empty($data['idempotency_key'])) {
            $existing = CuttingTask::query()
                ->where('created_by', $actor->id)
                ->where('idempotency_key', $data['idempotency_key'])
                ->first();
            if ($existing) {
                return $existing;
            }
        }

        $issuedWeight = round((float) ($data['issued_weight'] ?? 0), 3);
        $issuedQty = (int) ($data['issued_qty'] ?? 0);
        if ($issuedWeight <= 0) {
            throw new InvalidArgumentException('Issued weight must be greater than zero.');
        }

        $machine = Machine::query()->findOrFail((int) $data['machine_id']);
        if (! $machine->is_active || $machine->house_id !== $houseId) {
            throw new InvalidArgumentException('Selected machine must be active and belong to the chosen house.');
        }

        $departmentId = ! empty($data['department_id']) ? (int) $data['department_id'] : $machine->department_id;
        $department = $departmentId ? Department::query()->find($departmentId) : null;

        $task = DB::transaction(function () use (
            $data,
            $actor,
            $houseId,
            $departmentId,
            $department,
            $machine,
            $issuedQty,
            $issuedWeight
        ): CuttingTask {
            $inProdId = (int) $data['input_product_id'];
            $inVarId = (int) $data['input_variant_id'];
            $inColId = (int) $data['input_colour_id'];

            $available = $this->ledger->currentStockWeight($houseId, $inProdId, $inVarId, $inColId, StockBucket::Raw->value);
            if ($issuedWeight > $available + 0.001) {
                throw new InvalidArgumentException(
                    sprintf('Issued weight (%.3f kg) exceeds available raw stock (%.3f kg).', $issuedWeight, $available)
                );
            }

            $nextSeq = (CuttingTask::query()->max('id') ?? 0) + 1;
            while (CuttingTask::query()->where('task_number', 'CUT-'.str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT))->exists()) {
                $nextSeq++;
            }
            $taskNumber = 'CUT-'.str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);

            $task = CuttingTask::query()->create([
                'task_number' => $taskNumber,
                'qr_payload' => 'SD-CUT:'.$taskNumber,
                'house_id' => $houseId,
                'department_id' => $departmentId,
                'location_name' => $data['location_name'] ?? null,
                'machine_id' => $machine->id,
                'assigned_to' => $data['assigned_to'] ?? null,
                'input_product_id' => $inProdId,
                'input_variant_id' => $inVarId,
                'input_colour_id' => $inColId,
                'source_slip_id' => $data['source_slip_id'] ?? null,
                'output_product_id' => (int) $data['output_product_id'],
                'output_variant_id' => (int) $data['output_variant_id'],
                'output_colour_id' => (int) $data['output_colour_id'],
                'issued_qty' => $issuedQty,
                'issued_weight' => $issuedWeight,
                'balance_qty' => $issuedQty,
                'balance_weight' => $issuedWeight,
                'status' => CuttingTaskStatus::Pending,
                'started_at' => now(),
                'created_by' => $actor->id,
                'notes' => $data['notes'] ?? null,
                'idempotency_key' => $data['idempotency_key'] ?? null,
            ]);

            $this->ledger->append(
                houseId: $houseId,
                productId: $inProdId,
                variantId: $inVarId,
                colourId: $inColId,
                type: LedgerEntryType::Out,
                qtyDelta: -1 * $issuedQty,
                weightDelta: -1 * $issuedWeight,
                referenceType: 'cutting_issue',
                referenceId: $task->id,
                referenceCode: $taskNumber,
                actor: $actor,
                reason: 'Issued to '.$machine->name.' for '.$taskNumber,
                floor: $department?->code ?? DepartmentCode::BottomFloor->value,
                departmentId: $departmentId,
                locationName: $data['location_name'] ?? null,
                stockBucket: StockBucket::Raw->value,
            );

            $this->audit->log(
                actor: $actor,
                action: 'assigned_cutting_task',
                recordType: 'cutting_task',
                recordId: $task->id,
                recordLabel: $taskNumber,
                summary: sprintf('%s assigned %s to %s (Issued %.3f kg)', $actor->name, $taskNumber, $machine->name, $issuedWeight),
                afterValues: [
                    'machine' => $machine->name,
                    'issued_weight' => number_format($issuedWeight, 3, '.', '').' kg',
                    'status' => CuttingTaskStatus::Pending->value,
                ],
                houseId: $houseId,
            );

            return $task;
        });

        $this->cache->invalidateMany(['stock', 'dashboard']);

        return $task->fresh(['machine', 'house', 'department', 'assignee', 'inputProduct', 'inputVariant', 'inputColour', 'outputProduct', 'outputVariant', 'outputColour']);
    }

    public function complete(CuttingTask $task, array $data, User $actor): CuttingTask
    {
        if (! $this->permissions->canAccessHouse($actor, $task->house_id)) {
            throw new AuthorizationException(AppMessage::get('tl_api.house_forbidden'));
        }

        $completed = DB::transaction(function () use ($task, $data, $actor): CuttingTask {
            /** @var CuttingTask $locked */
            $locked = CuttingTask::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === CuttingTaskStatus::Completed) {
                throw new InvalidArgumentException('Cutting task is already completed.');
            }

            $issuedWeight = round((float) $locked->issued_weight, 3);
            $issuedQty = (int) $locked->issued_qty;

            $consumedWeight = round((float) ($data['consumed_weight'] ?? 0), 3);
            $consumedQty = (int) ($data['consumed_qty'] ?? 0);
            $outputWeight = round((float) ($data['output_weight'] ?? 0), 3);
            $outputQty = (int) ($data['output_qty'] ?? 0);

            if ($consumedWeight <= 0 || $consumedWeight > $issuedWeight + 0.001) {
                throw new InvalidArgumentException('Consumed weight must be greater than zero and cannot exceed issued weight.');
            }

            if ($outputWeight < 0 || $outputWeight > $consumedWeight + 0.001) {
                throw new InvalidArgumentException('Output weight cannot exceed consumed weight.');
            }

            if ($consumedQty < 0 || $outputQty < 0) {
                throw new InvalidArgumentException('Quantities cannot be negative.');
            }

            $balanceWeight = round(max(0.0, $issuedWeight - $consumedWeight), 3);
            $balanceQty = max(0, $issuedQty - $consumedQty);
            $wastageWeight = round(max(0.0, $consumedWeight - $outputWeight), 3);
            $wastagePercent = $consumedWeight > 0 ? round(($wastageWeight / $consumedWeight) * 100, 2) : 0.0;

            $locked->forceFill([
                'consumed_qty' => $consumedQty,
                'consumed_weight' => $consumedWeight,
                'output_qty' => $outputQty,
                'output_weight' => $outputWeight,
                'balance_qty' => $balanceQty,
                'balance_weight' => $balanceWeight,
                'wastage_weight' => $wastageWeight,
                'wastage_percent' => $wastagePercent,
                'status' => CuttingTaskStatus::Completed,
                'completed_at' => now(),
                'completed_by' => $actor->id,
                'notes' => $data['notes'] ?? $locked->notes,
            ])->save();

            $department = $locked->department_id ? Department::query()->find($locked->department_id) : null;

            if ($balanceWeight > 0.001 || $balanceQty > 0) {
                $this->ledger->append(
                    houseId: $locked->house_id,
                    productId: $locked->input_product_id,
                    variantId: $locked->input_variant_id,
                    colourId: $locked->input_colour_id,
                    type: LedgerEntryType::In,
                    qtyDelta: $balanceQty,
                    weightDelta: $balanceWeight,
                    referenceType: 'cutting_balance_return',
                    referenceId: $locked->id,
                    referenceCode: $locked->task_number,
                    actor: $actor,
                    reason: 'Unused cutting balance returned from '.$locked->task_number,
                    floor: $department?->code ?? DepartmentCode::BottomFloor->value,
                    departmentId: $locked->department_id,
                    locationName: $locked->location_name,
                    stockBucket: StockBucket::Raw->value,
                );
            }

            $this->audit->log(
                actor: $actor,
                action: 'completed_cutting_task',
                recordType: 'cutting_task',
                recordId: $locked->id,
                recordLabel: $locked->task_number,
                summary: sprintf(
                    '%s completed %s (Consumed %.3f kg, Output %.3f kg, Balance %.3f kg, Wastage %.3f kg)',
                    $actor->name,
                    $locked->task_number,
                    $consumedWeight,
                    $outputWeight,
                    $balanceWeight,
                    $wastageWeight
                ),
                beforeValues: ['status' => CuttingTaskStatus::Pending->value],
                afterValues: [
                    'status' => CuttingTaskStatus::Completed->value,
                    'consumed_weight' => number_format($consumedWeight, 3, '.', '').' kg',
                    'output_weight' => number_format($outputWeight, 3, '.', '').' kg',
                    'balance_weight' => number_format($balanceWeight, 3, '.', '').' kg',
                    'wastage_weight' => number_format($wastageWeight, 3, '.', '').' kg',
                ],
                houseId: $locked->house_id,
            );

            return $locked->fresh();
        });

        if (! empty($data['auto_transfer_to_house_work']) && (float) $completed->output_weight > 0) {
            return $this->transferToHouseWork($completed, $actor);
        }

        $this->cache->invalidateMany(['stock', 'dashboard']);

        return $completed;
    }

    public function transferToHouseWork(CuttingTask $task, User $actor): CuttingTask
    {
        if (! $this->permissions->canAccessHouse($actor, $task->house_id)) {
            throw new AuthorizationException(AppMessage::get('tl_api.house_forbidden'));
        }

        $transferred = DB::transaction(function () use ($task, $actor): CuttingTask {
            /** @var CuttingTask $locked */
            $locked = CuttingTask::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== CuttingTaskStatus::Completed) {
                throw new InvalidArgumentException('Complete the cutting task before transferring to House-Work Stock.');
            }

            if ($locked->transferred_to_house_work) {
                throw new InvalidArgumentException('Cut output has already been transferred to House-Work Stock.');
            }

            $outputWeight = round((float) $locked->output_weight, 3);
            $outputQty = (int) $locked->output_qty;
            if ($outputWeight <= 0 && $outputQty <= 0) {
                throw new InvalidArgumentException('Cutting output must be greater than zero to transfer.');
            }

            $department = $locked->department_id ? Department::query()->find($locked->department_id) : null;

            $this->ledger->append(
                houseId: $locked->house_id,
                productId: $locked->output_product_id,
                variantId: $locked->output_variant_id,
                colourId: $locked->output_colour_id,
                type: LedgerEntryType::In,
                qtyDelta: $outputQty,
                weightDelta: $outputWeight,
                referenceType: 'cutting_house_work',
                referenceId: $locked->id,
                referenceCode: $locked->task_number,
                actor: $actor,
                reason: 'Cut output transferred from '.$locked->task_number.' to House-Work Stock',
                floor: $department?->code ?? DepartmentCode::BottomFloor->value,
                departmentId: $locked->department_id,
                locationName: 'House-Work Stock',
                stockBucket: StockBucket::HouseWork->value,
            );

            $locked->forceFill([
                'transferred_to_house_work' => true,
                'house_work_transferred_at' => now(),
            ])->save();

            $this->audit->log(
                actor: $actor,
                action: 'transferred_cutting_house_work',
                recordType: 'cutting_task',
                recordId: $locked->id,
                recordLabel: $locked->task_number,
                summary: sprintf('%s transferred %.3f kg from %s to House-Work Stock', $actor->name, $outputWeight, $locked->task_number),
                beforeValues: ['transferred_to_house_work' => false],
                afterValues: ['transferred_to_house_work' => true, 'output_weight' => number_format($outputWeight, 3, '.', '').' kg'],
                houseId: $locked->house_id,
            );

            return $locked->fresh();
        });

        $this->cache->invalidateMany(['stock', 'dashboard']);

        return $transferred;
    }
}
