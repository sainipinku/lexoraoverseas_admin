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
use App\Support\AppMessage;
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
            throw new AuthorizationException(AppMessage::get('approvals.self_decide_forbidden'));
        }

        $hasActionPermission = match ($action) {
            'semi_approve' => $this->permissions->hasPermission($decider, PermissionKey::ApprovePart, $slip->house_id),
            'resolve_held' => $this->permissions->hasPermission($decider, PermissionKey::ApprovePart, $slip->house_id)
                || $this->permissions->hasPermission($decider, PermissionKey::ApproveSlips, $slip->house_id),
            default => $this->permissions->hasPermission($decider, PermissionKey::ApproveSlips, $slip->house_id),
        };

        if (! $hasActionPermission) {
            throw new AuthorizationException(AppMessage::get('approvals.no_permission'));
        }

        $updatedSlip = DB::transaction(function () use ($slip, $decider, $action, $payload): Slip {
            /** @var Slip $lockedSlip */
            $lockedSlip = Slip::query()->whereKey($slip->id)->lockForUpdate()->firstOrFail();

            if ($lockedSlip->created_by === $decider->id) {
                throw new AuthorizationException(AppMessage::get('approvals.self_decide_forbidden'));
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
                throw new InvalidArgumentException(AppMessage::get('approvals.no_remaining_weight'));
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
                    throw new InvalidArgumentException(AppMessage::get('approvals.invalid_approved_weight'));
                }

                $newlyApproved = $requestedApprove;
                $remainder = round($availablePool - $newlyApproved, 3);
                $newHeld = $undecided > 0 ? round($held + $remainder, 3) : $remainder;
                $auditAction = $newHeld > 0 ? 'semi_approved_slip' : 'approved_slip';
            } elseif ($action === 'reject') {
                if ($reason === null || $reason === '') {
                    throw new InvalidArgumentException(AppMessage::get('approvals.reject_reason_required'));
                }

                $newlyRejected = $availablePool;
                if ($undecided <= 0 && $held > 0) {
                    $newHeld = 0.0;
                }
                $auditAction = 'rejected_slip';
            } elseif ($action === 'resolve_held') {
                if ($held <= 0) {
                    throw new InvalidArgumentException(AppMessage::get('approvals.no_held_weight'));
                }

                $newlyApproved = round((float) ($payload['approve_weight'] ?? 0), 3);
                $newlyRejected = isset($payload['reject_weight'])
                    ? round((float) $payload['reject_weight'], 3)
                    : round($held - $newlyApproved, 3);

                if ($newlyApproved < 0 || $newlyRejected < 0 || abs(($newlyApproved + $newlyRejected) - $held) > 0.001) {
                    throw new InvalidArgumentException(AppMessage::get('approvals.held_weight_mismatch'));
                }

                if ($newlyRejected > 0 && ($reason === null || $reason === '')) {
                    throw new InvalidArgumentException(AppMessage::get('approvals.held_reject_reason_required'));
                }

                $newHeld = 0.0;
                $auditAction = $newlyRejected > 0 ? 'semi_approved_slip' : 'approved_slip';
            } else {
                throw new InvalidArgumentException(AppMessage::get('approvals.unsupported_action'));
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

                $department = $lockedSlip->department_id ? \App\Models\Department::query()->find($lockedSlip->department_id) : null;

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
                    floor: $department?->code ?? \App\Enums\DepartmentCode::BottomFloor->value,
                    departmentId: $lockedSlip->department_id,
                    locationName: $lockedSlip->location_name,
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
