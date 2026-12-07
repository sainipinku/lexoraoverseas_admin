<?php

namespace App\Services\Inventory;

use App\Enums\LedgerEntryType;
use App\Enums\PermissionKey;
use App\Enums\SlipStatus;
use App\Models\Slip;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PermissionService;
use App\Services\Cache\StockDeskCacheService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SlipApprovalService
{
    public function __construct(
        private readonly PermissionService $permissions,
        private readonly StockLedgerService $ledger,
        private readonly AuditLogger $audit,
        private readonly StockDeskCacheService $cache,
    ) {}

    public function decide(Slip $slip, User $decider, string $action, array $payload = []): Slip
    {
        if ($slip->created_by === $decider->id) {
            throw new AuthorizationException('You cannot approve or reject a slip you created.');
        }

        $requiredPermission = $action === 'semi_approve'
            ? PermissionKey::ApprovePart
            : PermissionKey::ApproveSlips;

        if (! $this->permissions->hasPermission($decider, $requiredPermission, $slip->house_id)) {
            throw new AuthorizationException('You do not have permission to perform this slip decision.');
        }

        $updatedSlip = DB::transaction(function () use ($slip, $decider, $action, $payload): Slip {
            /** @var Slip $lockedSlip */
            $lockedSlip = Slip::query()->whereKey($slip->id)->lockForUpdate()->firstOrFail();

            if ($lockedSlip->created_by === $decider->id) {
                throw new AuthorizationException('You cannot approve or reject a slip you created.');
            }

            $before = [
                'status' => $lockedSlip->status->value,
                'approved_weight' => number_format((float) $lockedSlip->approved_weight, 3, '.', '').' kg',
                'held_weight' => number_format((float) $lockedSlip->held_weight, 3, '.', '').' kg',
                'rejected_weight' => number_format((float) $lockedSlip->rejected_weight, 3, '.', '').' kg',
            ];

            $undecided = $lockedSlip->remainingUndecidedWeight();
            $held = round((float) $lockedSlip->held_weight, 3);
            $availablePool = $undecided > 0 ? $undecided : $held;

            if ($availablePool <= 0.0) {
                throw new InvalidArgumentException('This slip has no remaining weight left to decide.');
            }

            $newlyApproved = 0.0;
            $newlyRejected = 0.0;
            $newHeld = $held;
            $reason = isset($payload['reason']) ? trim((string) $payload['reason']) : null;
            $auditAction = 'approved_slip';

            if ($action === 'approve') {
                $newlyApproved = $availablePool;
                if ($undecided <= 0 && $held > 0) {
                    $newHeld = 0.0;
                }
                $auditAction = 'approved_slip';
            } elseif ($action === 'semi_approve') {
                $mode = (string) ($payload['mode'] ?? 'custom');
                $requestedApprove = match ($mode) {
                    'full' => $availablePool,
                    'half' => round($availablePool / 2, 3),
                    default => round((float) ($payload['approve_weight'] ?? 0), 3),
                };

                if ($requestedApprove <= 0 || $requestedApprove > $availablePool) {
                    throw new InvalidArgumentException('Approved weight must be greater than zero and cannot exceed remaining weight.');
                }

                $newlyApproved = $requestedApprove;
                $remainder = round($availablePool - $newlyApproved, 3);
                $newHeld = $undecided > 0 ? round($held + $remainder, 3) : $remainder;
                $auditAction = $newHeld > 0 ? 'semi_approved_slip' : 'approved_slip';
            } elseif ($action === 'reject') {
                if ($reason === null || $reason === '') {
                    throw new InvalidArgumentException('A reason is required when rejecting a slip.');
                }

                $newlyRejected = $availablePool;
                if ($undecided <= 0 && $held > 0) {
                    $newHeld = 0.0;
                }
                $auditAction = 'rejected_slip';
            } elseif ($action === 'resolve_held') {
                if ($held <= 0) {
                    throw new InvalidArgumentException('There is no held weight to resolve on this slip.');
                }

                $newlyApproved = round((float) ($payload['approve_weight'] ?? 0), 3);
                $newlyRejected = isset($payload['reject_weight'])
                    ? round((float) $payload['reject_weight'], 3)
                    : round($held - $newlyApproved, 3);

                if ($newlyApproved < 0 || $newlyRejected < 0 || abs(($newlyApproved + $newlyRejected) - $held) > 0.001) {
                    throw new InvalidArgumentException('Resolved approved and rejected weights must equal the held weight.');
                }

                if ($newlyRejected > 0 && ($reason === null || $reason === '')) {
                    throw new InvalidArgumentException('A reason is required when rejecting held weight.');
                }

                $newHeld = 0.0;
                $auditAction = $newlyRejected > 0 ? 'semi_approved_slip' : 'approved_slip';
            } else {
                throw new InvalidArgumentException('Unsupported slip decision action.');
            }

            $totalApproved = round((float) $lockedSlip->approved_weight + $newlyApproved, 3);
            $totalRejected = round((float) $lockedSlip->rejected_weight + $newlyRejected, 3);

            $status = $this->resolveStatus($totalApproved, $newHeld, $totalRejected, (float) $lockedSlip->net_weight);

            $lockedSlip->forceFill([
                'approved_weight' => $totalApproved,
                'held_weight' => $newHeld,
                'rejected_weight' => $totalRejected,
                'status' => $status,
                'decided_by' => $decider->id,
                'decided_at' => now(),
                'decision_reason' => $reason ?: $lockedSlip->decision_reason,
            ])->save();

            if ($newlyApproved > 0) {
                $qtyProportion = (float) $lockedSlip->net_weight > 0
                    ? (int) round(((float) $lockedSlip->qty) * ($newlyApproved / (float) $lockedSlip->net_weight))
                    : 0;

                $this->ledger->append(
                    houseId: $lockedSlip->house_id,
                    productId: $lockedSlip->product_id,
                    variantId: $lockedSlip->product_variant_id,
                    colourId: $lockedSlip->colour_id,
                    type: LedgerEntryType::In,
                    qtyDelta: $qtyProportion,
                    weightDelta: $newlyApproved,
                    referenceType: 'slip',
                    referenceId: $lockedSlip->id,
                    referenceCode: 'Slip #'.$lockedSlip->slip_number,
                    actor: $decider,
                    reason: $reason,
                );
            }

            $after = [
                'status' => $status->value,
                'approved_weight' => number_format($totalApproved, 3, '.', '').' kg',
                'held_weight' => number_format($newHeld, 3, '.', '').' kg',
                'rejected_weight' => number_format($totalRejected, 3, '.', '').' kg',
            ];

            $this->audit->log(
                actor: $decider,
                action: $auditAction,
                recordType: 'slip',
                recordId: $lockedSlip->id,
                recordLabel: 'Slip #'.$lockedSlip->slip_number,
                summary: sprintf(
                    '%s %s Slip #%s (+%.3f kg approved)',
                    $decider->name,
                    str_replace('_', ' ', $auditAction === 'rejected_slip' ? 'rejected' : ($newHeld > 0 ? 'semi-approved' : 'approved')),
                    $lockedSlip->slip_number,
                    $newlyApproved
                ),
                beforeValues: $before,
                afterValues: $after,
                houseId: $lockedSlip->house_id,
            );

            return $lockedSlip->fresh();
        });

        $this->cache->invalidateMany(['inbox', 'dashboard', 'stock']);

        return $updatedSlip;
    }

    private function resolveStatus(float $approved, float $held, float $rejected, float $net): SlipStatus
    {
        if ($held > 0.001) {
            return SlipStatus::OnHold;
        }

        if ($approved >= $net - 0.001) {
            return SlipStatus::Approved;
        }

        if ($approved <= 0.001 && $rejected > 0.001) {
            return SlipStatus::Rejected;
        }

        return SlipStatus::SemiApproved;
    }
}
