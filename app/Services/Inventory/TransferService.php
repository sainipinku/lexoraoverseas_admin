<?php

namespace App\Services\Inventory;

use App\Enums\DepartmentCode;
use App\Enums\LedgerEntryType;
use App\Enums\StockBucket;
use App\Enums\TransferStatus;
use App\Enums\TransferType;
use App\Models\Department;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PermissionService;
use App\Services\Cache\StockDeskCacheService;
use App\Support\AppMessage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class TransferService
{
    public function __construct(
        private readonly PermissionService $permissions,
        private readonly StockLedgerService $ledger,
        private readonly AuditLogger $audit,
        private readonly StockDeskCacheService $cache,
    ) {}

    public function create(array $data, User $actor): Transfer
    {
        $fromHouseId = (int) $data['from_house_id'];
        if (! $this->permissions->canAccessHouse($actor, $fromHouseId)) {
            throw new AuthorizationException(AppMessage::get('tl_api.transfer_forbidden_source'));
        }

        if (! empty($data['idempotency_key'])) {
            $existing = Transfer::query()
                ->where('created_by', $actor->id)
                ->where('idempotency_key', $data['idempotency_key'])
                ->first();
            if ($existing) {
                return $existing;
            }
        }

        $type = TransferType::from((string) $data['transfer_type']);
        $weight = round((float) ($data['weight'] ?? 0), 3);
        $qty = (int) ($data['qty'] ?? 0);
        $stockBucket = StockBucket::tryFrom((string) ($data['stock_bucket'] ?? StockBucket::Raw->value))?->value
            ?? StockBucket::Raw->value;

        if ($weight <= 0) {
            throw new InvalidArgumentException(AppMessage::get('tl_api.transfer_zero_weight'));
        }

        $toHouseId = ! empty($data['to_house_id']) ? (int) $data['to_house_id'] : null;
        $fromDeptId = ! empty($data['from_department_id']) ? (int) $data['from_department_id'] : null;
        $toDeptId = ! empty($data['to_department_id']) ? (int) $data['to_department_id'] : null;

        if ($type === TransferType::HouseTransfer && ! $toHouseId) {
            throw new InvalidArgumentException(AppMessage::get('tl_api.transfer_destination_required'));
        }

        if ($type === TransferType::HouseTransfer && $toHouseId === $fromHouseId && ! $toDeptId) {
            throw new InvalidArgumentException(AppMessage::get('tl_api.transfer_same_house'));
        }

        if ($type === TransferType::DepartmentTransfer) {
            $toHouseId = $toHouseId ?: $fromHouseId;
            if (! $toDeptId) {
                throw new InvalidArgumentException('Please select the receiving department.');
            }
        }

        if (in_array($type, [TransferType::ClientSale, TransferType::ClientSample], true)
            && empty($data['client_id'])
            && empty(trim((string) ($data['external_recipient_name'] ?? '')))
        ) {
            throw new InvalidArgumentException(AppMessage::get('tl_api.transfer_client_required'));
        }

        $transfer = DB::transaction(function () use (
            $data,
            $actor,
            $type,
            $fromHouseId,
            $toHouseId,
            $fromDeptId,
            $toDeptId,
            $stockBucket,
            $weight,
            $qty
        ): Transfer {
            $productId = (int) $data['product_id'];
            $variantId = (int) $data['product_variant_id'];
            $colourId = (int) $data['colour_id'];

            $available = $this->ledger->currentStockWeight($fromHouseId, $productId, $variantId, $colourId, $stockBucket);
            if ($weight > $available + 0.001) {
                throw new InvalidArgumentException(
                    sprintf('Transfer weight (%.3f kg) exceeds available stock (%.3f kg).', $weight, $available)
                );
            }

            $nextSeq = (Transfer::query()->max('id') ?? 0) + 310;
            while (Transfer::query()->where('memo_number', 'M-'.$nextSeq)->exists()) {
                $nextSeq++;
            }
            $memoNumber = $data['memo_number'] ?? ('M-'.$nextSeq);

            $status = $type->isInternal()
                ? TransferStatus::InTransit
                : TransferStatus::SentToClient;

            $isSample = (bool) ($data['is_sample'] ?? ($type === TransferType::ClientSample));

            $transfer = Transfer::query()->create([
                'memo_number' => $memoNumber,
                'transfer_type' => $type,
                'from_house_id' => $fromHouseId,
                'from_department_id' => $fromDeptId,
                'to_house_id' => $type->isInternal() ? $toHouseId : null,
                'to_department_id' => $type->isInternal() ? $toDeptId : null,
                'from_location' => $data['from_location'] ?? null,
                'to_location' => $data['to_location'] ?? null,
                'stock_bucket' => $stockBucket,
                'is_sample' => $isSample,
                'client_id' => $type->isExternal() ? ($data['client_id'] ?? null) : null,
                'external_recipient_name' => $type->isExternal() ? ($data['external_recipient_name'] ?? null) : null,
                'delivery_person_id' => $data['delivery_person_id'] ?? null,
                'product_id' => $productId,
                'product_variant_id' => $variantId,
                'colour_id' => $colourId,
                'qty' => $qty,
                'weight' => $weight,
                'status' => $status,
                'dispatched_at' => $data['dispatched_at'] ?? now(),
                'created_by' => $actor->id,
                'notes' => $data['notes'] ?? null,
                'idempotency_key' => $data['idempotency_key'] ?? null,
            ]);

            $fromDept = $fromDeptId ? Department::query()->find($fromDeptId) : null;
            $reason = match ($type) {
                TransferType::HouseTransfer => 'House transfer in transit',
                TransferType::DepartmentTransfer => 'Department transfer in transit',
                TransferType::ClientSample => 'Sample dispatch to client',
                TransferType::ClientSale => 'Sale dispatch to client',
            };

            $this->ledger->append(
                houseId: $fromHouseId,
                productId: $productId,
                variantId: $variantId,
                colourId: $colourId,
                type: LedgerEntryType::Out,
                qtyDelta: -1 * $qty,
                weightDelta: -1 * $weight,
                referenceType: 'transfer',
                referenceId: $transfer->id,
                referenceCode: 'Memo '.$memoNumber,
                actor: $actor,
                reason: $reason,
                floor: $fromDept?->code ?? DepartmentCode::BottomFloor->value,
                departmentId: $fromDeptId,
                locationName: $data['from_location'] ?? null,
                stockBucket: $stockBucket,
            );

            $this->audit->log(
                actor: $actor,
                action: 'created_transfer',
                recordType: 'transfer',
                recordId: $transfer->id,
                recordLabel: 'Memo '.$memoNumber,
                summary: sprintf('%s created %s (%s · %.3f kg)', $actor->name, $memoNumber, $type->label(), $weight),
                beforeValues: null,
                afterValues: ['status' => $status->value, 'weight' => number_format($weight, 3, '.', '').' kg'],
                houseId: $fromHouseId,
            );

            return $transfer;
        });

        $this->cache->invalidateMany(['stock', 'dashboard']);

        return $transfer;
    }

    public function confirm(Transfer $transfer, User $receiver): Transfer
    {
        if (! $transfer->transfer_type->isInternal() || $transfer->to_house_id === null) {
            throw new InvalidArgumentException(AppMessage::get('tl_api.transfer_confirm_type'));
        }

        if (! $this->permissions->canAccessHouse($receiver, $transfer->to_house_id)) {
            throw new AuthorizationException(AppMessage::get('tl_api.transfer_forbidden_destination'));
        }

        $confirmed = DB::transaction(function () use ($transfer, $receiver): Transfer {
            /** @var Transfer $locked */
            $locked = Transfer::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === TransferStatus::Confirmed) {
                return $locked;
            }

            if ($locked->status !== TransferStatus::InTransit) {
                throw new InvalidArgumentException(AppMessage::get('tl_api.transfer_not_in_transit'));
            }

            $locked->forceFill([
                'status' => TransferStatus::Confirmed,
                'confirmed_by' => $receiver->id,
                'confirmed_at' => now(),
            ])->save();

            $toDept = $locked->to_department_id ? Department::query()->find($locked->to_department_id) : null;

            $this->ledger->append(
                houseId: $locked->to_house_id,
                productId: $locked->product_id,
                variantId: $locked->product_variant_id,
                colourId: $locked->colour_id,
                type: LedgerEntryType::In,
                qtyDelta: $locked->qty,
                weightDelta: (float) $locked->weight,
                referenceType: 'transfer',
                referenceId: $locked->id,
                referenceCode: 'Memo '.$locked->memo_number,
                actor: $receiver,
                reason: 'Destination receipt confirmed',
                floor: $toDept?->code ?? DepartmentCode::BottomFloor->value,
                departmentId: $locked->to_department_id,
                locationName: $locked->to_location,
                stockBucket: $locked->stock_bucket?->value ?? StockBucket::Raw->value,
            );

            $this->audit->log(
                actor: $receiver,
                action: 'confirmed_transfer',
                recordType: 'transfer',
                recordId: $locked->id,
                recordLabel: 'Memo '.$locked->memo_number,
                summary: sprintf('%s confirmed receipt of Memo %s (%.3f kg)', $receiver->name, $locked->memo_number, (float) $locked->weight),
                beforeValues: ['status' => TransferStatus::InTransit->value],
                afterValues: ['status' => TransferStatus::Confirmed->value],
                houseId: $locked->to_house_id,
            );

            return $locked->fresh();
        });

        $this->cache->invalidateMany(['stock', 'dashboard']);

        return $confirmed;
    }
}
