<?php

namespace App\Services\Inventory;

use App\Enums\LedgerEntryType;
use App\Models\MixBatch;
use App\Models\Slip;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PermissionService;
use App\Services\Cache\StockDeskCacheService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class MixBatchService
{
    public function __construct(
        private readonly PermissionService $permissions,
        private readonly StockLedgerService $ledger,
        private readonly AuditLogger $audit,
        private readonly StockDeskCacheService $cache,
    ) {}

    public function create(array $data, User $actor): MixBatch
    {
        $houseId = (int) $data['house_id'];
        if (! $this->permissions->canAccessHouse($actor, $houseId)) {
            throw new AuthorizationException('You are not assigned to this house.');
        }

        if (! empty($data['idempotency_key'])) {
            $existing = MixBatch::query()
                ->where('created_by', $actor->id)
                ->where('idempotency_key', $data['idempotency_key'])
                ->first();
            if ($existing) {
                return $existing->load('slips');
            }
        }

        $slipsInput = $data['slips'] ?? [];
        if (empty($slipsInput)) {
            throw new InvalidArgumentException('At least one approved slip is required to create a mix batch.');
        }

        $outputWeight = round((float) ($data['output_weight'] ?? 0), 3);
        if ($outputWeight < 0) {
            throw new InvalidArgumentException('Output weight cannot be negative.');
        }

        $batch = DB::transaction(function () use ($data, $actor, $houseId, $slipsInput, $outputWeight): MixBatch {
            $slipIds = array_map(fn (array $item) => (int) $item['slip_id'], $slipsInput);
            $lockedSlips = Slip::query()
                ->whereIn('id', $slipIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $totalUsed = 0.0;
            $attachData = [];

            foreach ($slipsInput as $row) {
                $slipId = (int) $row['slip_id'];
                /** @var Slip|null $slip */
                $slip = $lockedSlips->get($slipId);
                if (! $slip || $slip->house_id !== $houseId) {
                    throw new InvalidArgumentException("Slip #{$slipId} is not valid for the selected house.");
                }

                $weightUsed = round((float) $row['weight_used'], 3);
                $qtyUsed = (int) ($row['qty_used'] ?? 0);

                if ($weightUsed <= 0) {
                    throw new InvalidArgumentException('Weight used from each slip must be greater than zero.');
                }

                $available = $slip->availableApprovedWeight();
                if ($weightUsed > $available + 0.001) {
                    throw new InvalidArgumentException(
                        sprintf('Used weight (%.3f kg) exceeds available approved weight (%.3f kg) on Slip #%s.', $weightUsed, $available, $slip->slip_number)
                    );
                }

                $totalUsed = round($totalUsed + $weightUsed, 3);
                $attachData[$slip->id] = [
                    'weight_used' => $weightUsed,
                    'qty_used' => $qtyUsed,
                ];
            }

            if ($outputWeight > $totalUsed + 0.001) {
                throw new InvalidArgumentException('Output weight cannot exceed total weight used (wastage cannot be below zero).');
            }

            $wastageWeight = round(max(0.0, $totalUsed - $outputWeight), 3);
            $wastagePercent = $totalUsed > 0 ? round(($wastageWeight / $totalUsed) * 100, 2) : 0.0;

            $nextSeq = (MixBatch::query()->max('id') ?? 0) + 77;
            while (MixBatch::query()->where('batch_number', 'B-'.$nextSeq)->exists()) {
                $nextSeq++;
            }
            $batchNumber = $data['batch_number'] ?? ('B-'.$nextSeq);

            $mixBatch = MixBatch::query()->create([
                'batch_number' => $batchNumber,
                'house_id' => $houseId,
                'destination_type' => $data['destination_type'] ?? 'top_floor',
                'destination_house_id' => $data['destination_house_id'] ?? null,
                'target_department_id' => $data['target_department_id'] ?? null,
                'total_used_weight' => $totalUsed,
                'output_weight' => $outputWeight,
                'wastage_weight' => $wastageWeight,
                'wastage_percent' => $wastagePercent,
                'qr_payload' => 'SD-BATCH:'.$batchNumber,
                'created_by' => $actor->id,
                'mixed_at' => $data['mixed_at'] ?? now(),
                'notes' => $data['notes'] ?? null,
                'idempotency_key' => $data['idempotency_key'] ?? null,
            ]);

            $mixBatch->slips()->attach($attachData);

            foreach ($attachData as $slipId => $usage) {
                /** @var Slip $slip */
                $slip = $lockedSlips->get($slipId);
                $slip->forceFill([
                    'consumed_weight' => round((float) $slip->consumed_weight + $usage['weight_used'], 3),
                ])->save();

                $this->ledger->append(
                    houseId: $houseId,
                    productId: $slip->product_id,
                    variantId: $slip->product_variant_id,
                    colourId: $slip->colour_id,
                    type: LedgerEntryType::Out,
                    qtyDelta: -1 * $usage['qty_used'],
                    weightDelta: -1 * $usage['weight_used'],
                    referenceType: 'mix_batch',
                    referenceId: $mixBatch->id,
                    referenceCode: 'Batch '.$mixBatch->batch_number,
                    actor: $actor,
                    reason: 'Consumed in mix batch '.$mixBatch->batch_number,
                );
            }

            $this->audit->log(
                actor: $actor,
                action: 'created_mix_batch',
                recordType: 'mix_batch',
                recordId: $mixBatch->id,
                recordLabel: 'Batch '.$mixBatch->batch_number,
                summary: sprintf('%s mixed Batch %s (Used %.3f kg, Output %.3f kg, Wastage %.3f kg)', $actor->name, $mixBatch->batch_number, $totalUsed, $outputWeight, $wastageWeight),
                beforeValues: null,
                afterValues: [
                    'used_weight' => number_format($totalUsed, 3, '.', '').' kg',
                    'output_weight' => number_format($outputWeight, 3, '.', '').' kg',
                    'wastage_weight' => number_format($wastageWeight, 3, '.', '').' kg',
                ],
                houseId: $houseId,
            );

            return $mixBatch->load('slips');
        });

        $this->cache->invalidateMany(['stock', 'dashboard']);

        return $batch;
    }
}
