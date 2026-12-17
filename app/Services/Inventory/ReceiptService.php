<?php

namespace App\Services\Inventory;

use App\Enums\PermissionKey;
use App\Enums\ReceiptPurpose;
use App\Enums\SlipStatus;
use App\Models\Receipt;
use App\Models\Slip;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PermissionService;
use App\Services\Cache\StockDeskCacheService;
use App\Support\AppMessage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ReceiptService
{
    public function __construct(
        private readonly PermissionService $permissions,
        private readonly SlipApprovalService $approvals,
        private readonly AuditLogger $audit,
        private readonly StockDeskCacheService $cache,
    ) {}

    public function create(array $data, User $actor, bool $verifyNow = false, ?User $weighedBy = null): Receipt
    {
        $houseId = (int) $data['house_id'];
        $weigher = $weighedBy ?: $actor;

        if ($verifyNow) {
            if ($weigher->id === $actor->id) {
                throw new InvalidArgumentException(AppMessage::get('stock.self_verify_forbidden'));
            }
            if (! $this->permissions->hasPermission($actor, PermissionKey::ApproveSlips, $houseId)) {
                throw new AuthorizationException(AppMessage::get('approvals.no_permission'));
            }
        }

        if (! empty($data['idempotency_key'])) {
            $existing = Receipt::query()
                ->with('slips')
                ->where('created_by', $weigher->id)
                ->where('idempotency_key', $data['idempotency_key'])
                ->first();
            if ($existing) {
                return $existing;
            }
        }

        $purpose = ReceiptPurpose::tryFrom((string) ($data['receipt_purpose'] ?? ReceiptPurpose::Purchase->value))
            ?? ReceiptPurpose::Purchase;

        $receipt = DB::transaction(function () use ($data, $weigher, $houseId, $purpose): Receipt {
            $nextReceiptSeq = (Receipt::query()->max('id') ?? 0) + 231;
            while (Receipt::query()->where('receipt_number', 'R-'.str_pad((string) $nextReceiptSeq, 4, '0', STR_PAD_LEFT))->exists()) {
                $nextReceiptSeq++;
            }
            $receiptNumber = 'R-'.str_pad((string) $nextReceiptSeq, 4, '0', STR_PAD_LEFT);

            $receipt = Receipt::query()->create([
                'receipt_number' => $receiptNumber,
                'house_id' => $houseId,
                'department_id' => $data['department_id'] ?? null,
                'location_name' => isset($data['location_name']) ? trim((string) $data['location_name']) ?: null : null,
                'receipt_purpose' => $purpose->value,
                'purchase_reference' => $data['purchase_reference'] ?? null,
                'purchase_date' => $data['purchase_date'] ?? null,
                'is_sample' => (bool) ($data['is_sample'] ?? ($purpose === ReceiptPurpose::Sample)),
                'sample_reference' => $data['sample_reference'] ?? null,
                'supplier_id' => $data['supplier_id'] ?? null,
                'client_id' => $data['client_id'] ?? null,
                'delivery_person_id' => $data['delivery_person_id'] ?? null,
                'vehicle_number' => $data['vehicle_number'] ?? null,
                'received_at' => $data['received_at'] ?? now(),
                'created_by' => $weigher->id,
                'notes' => $data['notes'] ?? null,
                'idempotency_key' => $data['idempotency_key'] ?? null,
            ]);

            foreach ($data['slips'] as $slipData) {
                $gross = round((float) $slipData['gross_weight'], 3);
                $tare = round((float) ($slipData['tare_weight'] ?? 0), 3);
                $net = round(max(0.0, $gross - $tare), 3);
                if ($net <= 0) {
                    throw new InvalidArgumentException('Net weight (gross minus tare) must be positive.');
                }

                $nextSlipSeq = (Slip::query()->max('id') ?? 0) + 1043;
                while (Slip::query()->where('slip_number', (string) $nextSlipSeq)->exists()) {
                    $nextSlipSeq++;
                }
                $slipNumber = (string) $nextSlipSeq;

                $slip = Slip::query()->create([
                    'slip_number' => $slipNumber,
                    'receipt_id' => $receipt->id,
                    'house_id' => $houseId,
                    'department_id' => $data['department_id'] ?? null,
                    'location_name' => isset($data['location_name']) ? trim((string) $data['location_name']) ?: null : null,
                    'product_id' => $slipData['product_id'],
                    'product_variant_id' => $slipData['product_variant_id'],
                    'colour_id' => $slipData['colour_id'],
                    'qty' => (int) ($slipData['qty'] ?? 0),
                    'gross_weight' => $gross,
                    'tare_weight' => $tare,
                    'net_weight' => $net,
                    'status' => SlipStatus::Pending,
                    'qr_payload' => 'SD-SLIP:'.$slipNumber,
                    'created_by' => $weigher->id,
                    'notes' => $slipData['notes'] ?? null,
                    'idempotency_key' => $slipData['idempotency_key'] ?? null,
                ]);

                $this->audit->log(
                    actor: $weigher,
                    action: 'weighed_slip',
                    recordType: 'slip',
                    recordId: $slip->id,
                    recordLabel: 'Slip #'.$slip->slip_number,
                    summary: sprintf('%s weighed Slip #%s (%.3f kg)', $weigher->name, $slip->slip_number, $net),
                    afterValues: ['status' => SlipStatus::Pending->value, 'net_weight' => number_format($net, 3, '.', '').' kg'],
                    houseId: $houseId,
                );
            }

            return $receipt->load('slips');
        });

        if ($verifyNow) {
            foreach ($receipt->slips as $slip) {
                $this->approvals->decide($slip, $actor, 'approve');
            }
            $receipt->load('slips');
        }

        $this->cache->invalidateMany(['inbox', 'dashboard', 'stock']);

        return $receipt;
    }
}
