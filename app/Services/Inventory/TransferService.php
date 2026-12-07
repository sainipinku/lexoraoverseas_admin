<?php

namespace App\Services\Inventory;

use App\Enums\LedgerEntryType;
use App\Enums\TransferStatus;
use App\Enums\TransferType;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PermissionService;
use App\Services\Cache\StockDeskCacheService;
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
            throw new AuthorizationException('You are not assigned to the source house.');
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

        if ($weight <= 0) {
            throw new InvalidArgumentException('Transfer weight must be greater than zero.');
        }

        if ($type === TransferType::HouseTransfer && empty($data['to_house_id'])) {
            throw new InvalidArgumentException('Destination house is required for a house transfer.');
        }

        if ($type === TransferType::HouseTransfer && (int) $data['to_house_id'] === $fromHouseId) {
            throw new InvalidArgumentException('Destination house must differ from source house.');
        }

        if ($type === TransferType::ClientSale && empty($data['client_id'])) {
            throw new InvalidArgumentException('Client is required for a client sale transfer.');
        }

        $transfer = DB::transaction(function () use ($data, $actor, $type, $fromHouseId, $weight, $qty): Transfer {
            $productId = (int) $data['product_id'];
            $variantId = (int) $data['product_variant_id'];
            $colourId = (int) $data['colour_id'];

            $available = $this->ledger->currentRawStockWeight($fromHouseId, $productId, $variantId, $colourId);
            if ($weight > $available + 0.001) {
                throw new InvalidArgumentException(
                    sprintf('Transfer weight (%.3f kg) exceeds available raw stock (%.3f kg).', $weight, $available)
                );
            }

            $nextSeq = (Transfer::query()->max('id') ?? 0) + 310;
            while (Transfer::query()->where('memo_number', 'M-'.$nextSeq)->exists()) {
                $nextSeq++;
            }
            $memoNumber = $data['memo_number'] ?? ('M-'.$nextSeq);

            $status = $type === TransferType::HouseTransfer
                ? TransferStatus::InTransit
                : TransferStatus::SentToClient;

            $transfer = Transfer::query()->create([
                'memo_number' => $memoNumber,
                'transfer_type' => $type,
                'from_house_id' => $fromHouseId,
                'to_house_id' => $type === TransferType::HouseTransfer ? (int) $data['to_house_id'] : null,
                'client_id' => $type === TransferType::ClientSale ? (int) $data['client_id'] : null,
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
                reason: $type === TransferType::HouseTransfer ? 'House transfer in transit' : 'Sale dispatch to client',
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

    public function confirm(Transfer $transfer, User $receiverTl): Transfer
    {
        if ($transfer->transfer_type !== TransferType::HouseTransfer || $transfer->to_house_id === null) {
            throw new InvalidArgumentException('Only house-to-house transfers require destination receipt confirmation.');
        }

        if (! $this->permissions->canAccessHouse($receiverTl, $transfer->to_house_id)) {
            throw new AuthorizationException('You are not assigned to the destination house for this transfer.');
        }

        $confirmed = DB::transaction(function () use ($transfer, $receiverTl): Transfer {
            /** @var Transfer $locked */
            $locked = Transfer::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === TransferStatus::Confirmed) {
                return $locked;
            }

            if ($locked->status !== TransferStatus::InTransit) {
                throw new InvalidArgumentException('Transfer is not currently in transit.');
            }

            $locked->forceFill([
                'status' => TransferStatus::Confirmed,
                'confirmed_by' => $receiverTl->id,
                'confirmed_at' => now(),
            ])->save();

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
                actor: $receiverTl,
                reason: 'Destination house receipt confirmed',
            );

            $this->audit->log(
                actor: $receiverTl,
                action: 'confirmed_transfer',
                recordType: 'transfer',
                recordId: $locked->id,
                recordLabel: 'Memo '.$locked->memo_number,
                summary: sprintf('%s confirmed receipt of Memo %s (%.3f kg)', $receiverTl->name, $locked->memo_number, (float) $locked->weight),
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
