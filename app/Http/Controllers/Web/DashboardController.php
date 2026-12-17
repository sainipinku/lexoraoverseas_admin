<?php

namespace App\Http\Controllers\Web;

use App\Enums\PermissionKey;
use App\Enums\SlipStatus;
use App\Enums\TransferStatus;
use App\Exceptions\WebPagePermissionDeniedException;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Slip;
use App\Models\StockLedgerEntry;
use App\Models\Transfer;
use App\Services\Auth\PermissionService;
use App\Services\Cache\StockDeskCacheService;
use App\Services\Inventory\StockLedgerService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(
        Request $request,
        StockDeskCacheService $cache,
        StockLedgerService $ledger,
        PermissionService $permissions,
    ): Response|RedirectResponse {
        $user = $request->user();
        if (! $user) {
            return Inertia::render('Auth/Login');
        }

        $houseId = $request->session()->get('selected_house_id');
        $houseInt = $houseId ? (int) $houseId : null;
        if (! $permissions->hasEffectivePermission($user, PermissionKey::SeeHome, $houseInt)) {
            throw new WebPagePermissionDeniedException('Permission denied.');
        }

        $houseKey = $houseId ? (string) $houseId : 'all';

        $searchError = null;
        if ($searchSlip = trim((string) $request->query('find_slip', ''))) {
            $found = Slip::query()
                ->where('slip_number', ltrim($searchSlip, '#'))
                ->first();
            if ($found) {
                $canOpenSlip = $permissions->hasPermission($user, PermissionKey::ApproveSlips, $found->house_id)
                    || $permissions->hasPermission($user, PermissionKey::ApprovePart, $found->house_id);

                if (! $canOpenSlip) {
                    $searchError = 'You do not have permission to review slips.';
                } else {
                    return redirect()->route('approvals.show', $found);
                }
            } else {
                $searchError = "No slip found matching #{$searchSlip}.";
            }
        }

        $payload = $cache->remember('dashboard', "home:{$houseKey}", 60, function () use ($houseId, $ledger): array {
            $pendingSlipsQuery = Slip::query()
                ->with(['product', 'variant', 'colour', 'house', 'creator'])
                ->whereIn('status', [SlipStatus::Pending->value, SlipStatus::OnHold->value])
                ->when($houseId, fn ($q) => $q->where('house_id', $houseId))
                ->orderBy('created_at');

            $waitingCount = (clone $pendingSlipsQuery)->count();
            $oldestSlip = (clone $pendingSlipsQuery)->first();
            $oldestDays = $oldestSlip ? max(1, (int) Carbon::parse($oldestSlip->created_at)->diffInDays(now())) : 0;

            $todaySlipsQuery = Slip::query()
                ->when($houseId, fn ($q) => $q->where('house_id', $houseId))
                ->where('created_at', '>=', now()->startOfDay());

            $slipsTodayCount = (clone $todaySlipsQuery)->count();
            $slipsTodayWeight = round((float) (clone $todaySlipsQuery)->sum('net_weight'), 3);

            $rawStockTotal = round((float) StockLedgerEntry::query()
                ->when($houseId, fn ($q) => $q->where('house_id', $houseId))
                ->sum('weight_delta'), 3);

            $inTransitCount = Transfer::query()
                ->where('status', TransferStatus::InTransit->value)
                ->when($houseId, fn ($q) => $q->where(function ($inner) use ($houseId) {
                    $inner->where('from_house_id', $houseId)->orWhere('to_house_id', $houseId);
                }))
                ->count();

            $waitingForYou = (clone $pendingSlipsQuery)->limit(3)->get()->map(fn (Slip $s) => [
                'id' => $s->id,
                'slip_number' => $s->slip_number,
                'product_name' => $s->product?->name,
                'weight' => round((float) $s->net_weight, 1),
                'days' => max(1, (int) Carbon::parse($s->created_at)->diffInDays(now())),
            ])->values()->all();

            $houseStock = $ledger->houseRawStockSummary($houseId ? (int) $houseId : null)->values()->all();

            $latestActivity = AuditLog::query()
                ->when($houseId, fn ($q) => $q->where('house_id', $houseId))
                ->latest('id')
                ->limit(4)
                ->get(['id', 'summary', 'record_label', 'created_at'])
                ->map(fn (AuditLog $log) => [
                    'id' => $log->id,
                    'summary' => $log->summary,
                    'record_label' => $log->record_label,
                    'created_at' => $log->created_at?->format('d M, g:i A'),
                ])->values()->all();

            return [
                'metrics' => [
                    'waiting_for_approval' => $waitingCount,
                    'oldest_days' => $oldestDays,
                    'slips_today_count' => $slipsTodayCount,
                    'slips_today_weight' => $slipsTodayWeight,
                    'raw_stock_weight' => $rawStockTotal,
                    'in_transit' => $inTransitCount,
                ],
                'waitingForYou' => $waitingForYou,
                'houseStock' => $houseStock,
                'latestActivity' => $latestActivity,
            ];
        });

        return Inertia::render('Dashboard/Home', [
            ...$payload,
            'searchError' => $searchError,
        ]);
    }
}
