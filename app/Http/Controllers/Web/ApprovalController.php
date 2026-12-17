<?php

namespace App\Http\Controllers\Web;

use App\Enums\PermissionKey;
use App\Enums\SlipStatus;
use App\Exceptions\WebPagePermissionDeniedException;
use App\Http\Controllers\Controller;
use App\Models\House;
use App\Models\Product;
use App\Models\Slip;
use App\Services\Auth\PermissionService;
use App\Services\Cache\StockDeskCacheService;
use App\Services\Inventory\SlipApprovalService;
use App\Support\SqlSearch;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class ApprovalController extends Controller
{
    public function index(Request $request, StockDeskCacheService $cache, PermissionService $permissions): Response
    {
        $user = $request->user();
        $tab = (string) $request->query('tab', 'waiting');
        $search = trim((string) $request->query('search', ''));
        $houseId = $request->query('house_id') ?: $request->session()->get('selected_house_id');
        $productId = $request->query('product_id');
        $date = $request->query('date');

        $allowedHouseIds = $permissions->permittedActiveHouseIds($user, [PermissionKey::ApproveSlips, PermissionKey::ApprovePart]);
        if ($houseId !== null && $houseId !== '') {
            $targetHouseId = (int) $houseId;
            if (! $permissions->hasAnyEffectivePermission($user, [PermissionKey::ApproveSlips, PermissionKey::ApprovePart], $targetHouseId)) {
                throw new WebPagePermissionDeniedException('Permission denied.');
            }
        } elseif (! $user->isSuperAdmin() && empty($allowedHouseIds) && ! $permissions->hasAnyEffectivePermission($user, [PermissionKey::ApproveSlips, PermissionKey::ApprovePart])) {
            throw new WebPagePermissionDeniedException('Permission denied.');
        }

        $scopeByAllowedHouses = ! $user->isSuperAdmin() && ! $houseId && ! empty($allowedHouseIds);
        $cacheScope = $houseId ?: ($scopeByAllowedHouses ? 'u'.$user->id : 'all');

        $counts = $cache->remember('inbox', 'tab_counts:'.$cacheScope, 45, function () use ($houseId, $scopeByAllowedHouses, $allowedHouseIds): array {
            $base = Slip::query()
                ->when($houseId, fn ($q) => $q->where('house_id', $houseId))
                ->when($scopeByAllowedHouses, fn ($q) => $q->whereIn('house_id', $allowedHouseIds));

            return [
                'waiting' => (clone $base)->where('status', SlipStatus::Pending->value)->count(),
                'on_hold' => (clone $base)->where('status', SlipStatus::OnHold->value)->count(),
                'approved' => (clone $base)->whereIn('status', [SlipStatus::Approved->value, SlipStatus::SemiApproved->value])->count(),
                'rejected' => (clone $base)->where('status', SlipStatus::Rejected->value)->count(),
                'all' => (clone $base)->count(),
            ];
        });

        $slips = Slip::query()
            ->with(['product', 'variant', 'colour', 'house', 'creator'])
            ->when($houseId, fn ($q) => $q->where('house_id', $houseId))
            ->when($scopeByAllowedHouses, fn ($q) => $q->whereIn('house_id', $allowedHouseIds))
            ->when($productId, fn ($q) => $q->where('product_id', $productId))
            ->when($date, fn ($q) => $q->whereDate('created_at', $date))
            ->when($tab === 'waiting', fn ($q) => $q->where('status', SlipStatus::Pending->value))
            ->when($tab === 'on_hold', fn ($q) => $q->where('status', SlipStatus::OnHold->value))
            ->when($tab === 'approved', fn ($q) => $q->whereIn('status', [SlipStatus::Approved->value, SlipStatus::SemiApproved->value]))
            ->when($tab === 'rejected', fn ($q) => $q->where('status', SlipStatus::Rejected->value))
            ->when($search !== '', function ($q) use ($search) {
                $clean = ltrim($search, '#');
                $q->where(function ($inner) use ($clean) {
                    SqlSearch::applyLike($inner, 'slip_number', $clean)
                        ->orWhereHas('product', fn ($pq) => SqlSearch::applyLike($pq, 'name', $clean))
                        ->orWhereHas('creator', fn ($uq) => SqlSearch::applyLike($uq, 'name', $clean));
                });
            })
            ->orderBy('created_at', 'asc')
            ->paginate(12)
            ->withQueryString()
            ->through(fn (Slip $s) => [
                'id' => $s->id,
                'slip_number' => $s->slip_number,
                'product_label' => sprintf('%s · %s · %s', $s->product?->name, $s->variant?->name, $s->colour?->name),
                'house_name' => $s->house?->name,
                'creator_name' => $s->creator?->name,
                'created_at_label' => $s->created_at?->format('d M Y, g:i A'),
                'net_weight' => round((float) $s->net_weight, 1),
                'approved_weight' => round((float) $s->approved_weight, 1),
                'held_weight' => round((float) $s->held_weight, 1),
                'status' => $s->status->value,
                'status_label' => $s->status->label(),
                'waiting_days' => max(1, (int) Carbon::parse($s->created_at)->diffInDays(now())),
            ]);

        return Inertia::render('Approvals/Inbox', [
            'slips' => $slips,
            'counts' => $counts,
            'filters' => [
                'tab' => $tab,
                'search' => $search,
                'house_id' => $houseId ? (int) $houseId : null,
                'product_id' => $productId ? (int) $productId : null,
                'date' => $date,
            ],
            'filterOptions' => [
                'houses' => House::query()
                    ->when(! $user->isSuperAdmin() && ! empty($allowedHouseIds), fn ($q) => $q->whereIn('id', $allowedHouseIds))
                    ->orderBy('id')
                    ->get(['id', 'name']),
                'products' => Product::query()->orderBy('name')->get(['id', 'name']),
            ],
        ]);
    }

    public function show(Request $request, Slip $slip, PermissionService $permissions): Response
    {
        $slip->load(['product', 'variant', 'colour', 'house', 'creator', 'decider', 'receipt.supplier', 'receipt.client']);
        $user = $request->user();

        $canApproveFull = $user ? $permissions->hasPermission($user, PermissionKey::ApproveSlips, $slip->house_id) : false;
        $canApprovePart = $user ? $permissions->hasPermission($user, PermissionKey::ApprovePart, $slip->house_id) : false;

        if (! $canApproveFull && ! $canApprovePart) {
            throw new WebPagePermissionDeniedException('Permission denied.');
        }

        return Inertia::render('Approvals/ReviewSlip', [
            'slip' => [
                'id' => $slip->id,
                'slip_number' => $slip->slip_number,
                'status' => $slip->status->value,
                'status_label' => $slip->status->label(),
                'gross_weight' => number_format((float) $slip->gross_weight, 3, '.', ''),
                'tare_weight' => number_format((float) $slip->tare_weight, 3, '.', ''),
                'net_weight' => number_format((float) $slip->net_weight, 3, '.', ''),
                'approved_weight' => number_format((float) $slip->approved_weight, 3, '.', ''),
                'held_weight' => number_format((float) $slip->held_weight, 3, '.', ''),
                'rejected_weight' => number_format((float) $slip->rejected_weight, 3, '.', ''),
                'remaining_undecided_weight' => $slip->remainingUndecidedWeight(),
                'product_label' => sprintf('%s · %s · %s', $slip->product?->name, $slip->variant?->name, $slip->colour?->name),
                'house_name' => $slip->house?->name,
                'creator_name' => $slip->creator?->name,
                'supplier_name' => $slip->receipt?->supplier?->name ?? $slip->receipt?->client?->name ?? 'Direct Entry',
                'vehicle_number' => $slip->receipt?->vehicle_number,
                'created_at_label' => $slip->created_at?->format('d M Y, g:i A'),
                'decision_reason' => $slip->decision_reason,
                'notes' => $slip->notes,
                'can_decide' => $user && $slip->created_by !== $user->id && ($slip->remainingUndecidedWeight() > 0 || (float) $slip->held_weight > 0),
                'can_approve_full' => $canApproveFull,
                'can_approve_part' => $canApprovePart,
                'can_reject' => $canApproveFull,
                'is_creator' => $user && $slip->created_by === $user->id,
            ],
        ]);
    }

    public function decide(Request $request, Slip $slip, SlipApprovalService $service): RedirectResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'in:approve,semi_approve,reject,resolve_held'],
            'mode' => ['nullable', 'in:full,half,custom'],
            'approve_weight' => ['nullable', 'numeric', 'min:0'],
            'reject_weight' => ['nullable', 'numeric', 'min:0'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $service->decide($slip, $request->user(), $validated['action'], $validated);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            return $this->backWithError($e->getMessage(), [], 'decision');
        }

        return $this->routeWithSuccess('approvals.index', [], 'approvals.slip_updated', ['slip' => $slip->slip_number]);
    }
}
