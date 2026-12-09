<?php

namespace App\Http\Controllers\Web;

use App\Enums\DepartmentCode;
use App\Enums\LedgerEntryType;
use App\Enums\PermissionKey;
use App\Enums\SlipStatus;
use App\Enums\TransferStatus;
use App\Http\Controllers\Controller;
use App\Models\House;
use App\Models\MixBatch;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantColour;
use App\Models\Receipt;
use App\Models\Slip;
use App\Models\StockLedgerEntry;
use App\Models\Transfer;
use App\Services\Auth\PermissionService;
use App\Services\Inventory\StockLedgerService;
use App\Services\Masters\ProductHierarchyValidator;
use App\Support\AppMessage;
use App\Support\SqlSearch;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class StockController extends Controller
{
    public function receipts(Request $request): Response
    {
        $houseId = $request->query('house_id') ?: $request->session()->get('selected_house_id');
        $from = $request->query('from');
        $to = $request->query('to');
        $partyId = $request->query('party_id');
        $receiptNumber = trim((string) $request->query('receipt_number', ''));

        $baseQuery = Receipt::query()
            ->with(['house', 'supplier', 'client', 'deliveryPerson', 'slips.product', 'slips.variant', 'slips.colour'])
            ->when($houseId, fn ($q) => $q->where('house_id', $houseId))
            ->when($from, fn ($q) => $q->whereDate('received_at', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('received_at', '<=', $to))
            ->when($partyId, fn ($q) => $q->where(fn ($sub) => $sub->where('supplier_id', $partyId)->orWhere('client_id', $partyId)))
            ->when($receiptNumber !== '', fn ($q) => SqlSearch::applyLike($q, 'receipt_number', $receiptNumber));

        $receiptIds = (clone $baseQuery)->pluck('id');
        $slipStats = Slip::query()->whereIn('receipt_id', $receiptIds);

        $receipts = $baseQuery
            ->latest('received_at')
            ->paginate(12)
            ->withQueryString()
            ->through(function (Receipt $r) {
                $pendingCount = $r->slips->whereIn('status', [SlipStatus::Pending, SlipStatus::OnHold])->count();
                $totalWeight = round((float) $r->slips->sum('net_weight'), 1);

                return [
                    'id' => $r->id,
                    'receipt_number' => $r->receipt_number,
                    'date_label' => $r->received_at?->format('d M Y'),
                    'from_name' => $r->supplier?->name ?? $r->client?->name ?? 'Direct',
                    'house_name' => $r->house?->name,
                    'vehicle_number' => $r->vehicle_number,
                    'slips_count' => $r->slips->count(),
                    'total_weight' => $totalWeight,
                    'status_label' => $pendingCount === 0 ? 'All approved' : "{$pendingCount} waiting",
                    'all_approved' => $pendingCount === 0,
                    'slips' => $r->slips->map(fn (Slip $s) => [
                        'id' => $s->id,
                        'slip_number' => $s->slip_number,
                        'product_label' => sprintf('%s · %s · %s', $s->product?->name, $s->variant?->name, $s->colour?->name),
                        'net_weight' => round((float) $s->net_weight, 1),
                        'approved_weight' => round((float) $s->approved_weight, 1),
                        'status_label' => $s->status->label(),
                    ])->values()->all(),
                ];
            });

        return Inertia::render('Stock/Receipts', [
            'receipts' => $receipts,
            'stats' => [
                'receipts_count' => $receiptIds->count(),
                'slips_count' => (clone $slipStats)->count(),
                'total_weight' => round((float) (clone $slipStats)->sum('net_weight'), 1),
                'approved_weight' => round((float) (clone $slipStats)->sum('approved_weight'), 1),
            ],
            'filters' => [
                'from' => $from,
                'to' => $to,
                'house_id' => $houseId ? (int) $houseId : null,
                'party_id' => $partyId ? (int) $partyId : null,
                'receipt_number' => $receiptNumber,
            ],
            'filterOptions' => [
                'houses' => House::query()->orderBy('id')->get(['id', 'name']),
                'parties' => Party::query()->orderBy('name')->get(['id', 'name', 'type']),
            ],
        ]);
    }

    public function rawStock(Request $request, StockLedgerService $ledger, PermissionService $permissions): Response
    {
        $houseId = $request->query('house_id') ?: $request->session()->get('selected_house_id');
        $productId = $request->query('product_id');
        $variantId = $request->query('variant_id');
        $colourId = $request->query('colour_id');
        $user = $request->user();

        $activeHouses = House::query()->where('is_active', true)->orderBy('id')->get(['id', 'name']);
        $manageableHouseIds = $activeHouses
            ->filter(fn (House $h) => $permissions->hasPermission($user, PermissionKey::ManageRawStock, $h->id))
            ->pluck('id')
            ->values()
            ->all();

        $houseCards = $ledger->houseRawStockSummary()->values()->all();
        $rows = $ledger->rawStockBreakdown([
            'house_id' => $houseId,
            'product_id' => $productId,
            'variant_id' => $variantId,
            'colour_id' => $colourId,
        ])->map(fn (array $row): array => [
            ...$row,
            'can_manage' => $permissions->hasPermission($user, PermissionKey::ManageRawStock, (int) $row['house_id']),
        ])->values()->all();

        return Inertia::render('Stock/RawStock', [
            'houseCards' => $houseCards,
            'rows' => $rows,
            'canAddStock' => count($manageableHouseIds) > 0,
            'manageableHouseIds' => $manageableHouseIds,
            'filters' => [
                'house_id' => $houseId ? (int) $houseId : null,
                'product_id' => $productId ? (int) $productId : null,
                'variant_id' => $variantId ? (int) $variantId : null,
                'colour_id' => $colourId ? (int) $colourId : null,
            ],
            'filterOptions' => [
                'houses' => House::query()->orderBy('id')->get(['id', 'name']),
                'products' => Product::query()->with('variants.colours')->orderBy('name')->get(['id', 'name']),
            ],
            'formOptions' => [
                'houses' => $activeHouses->filter(fn (House $h) => in_array($h->id, $manageableHouseIds, true))->values()->all(),
                'products' => Product::query()
                    ->where('is_active', true)
                    ->with([
                        'variants' => fn ($vq) => $vq->where('is_active', true)
                            ->orderBy('name')
                            ->with(['colours' => fn ($cq) => $cq->where('is_active', true)->orderBy('name')]),
                    ])
                    ->orderBy('name')
                    ->get(['id', 'name']),
                'floors' => array_map(fn (DepartmentCode $c) => ['value' => $c->value, 'label' => $c->label()], DepartmentCode::cases()),
            ],
        ]);
    }

    public function storeRawStock(
        Request $request,
        PermissionService $permissions,
        StockLedgerService $ledger,
        ProductHierarchyValidator $hierarchy,
    ): RedirectResponse {
        $validated = $request->validate([
            'house_id' => ['required', 'integer', Rule::exists('houses', 'id')->whereNull('deleted_at')->where('is_active', true)],
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'colour_id' => ['required', 'integer', 'exists:product_variant_colours,id'],
            'floor' => ['nullable', 'in:bottom_floor,top_floor,mid_floor'],
            'qty' => ['nullable', 'integer', 'min:0'],
            'weight' => ['required', 'numeric', 'min:0'],
            'reference_code' => ['nullable', 'string', 'max:64'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $this->assertCanManageRawStock($request, $permissions, (int) $validated['house_id']);

        if ($errors = $hierarchy->validate((int) $validated['product_id'], (int) $validated['product_variant_id'], (int) $validated['colour_id'])) {
            foreach ($errors as $errMsg) {
                $this->notifyError((string) $errMsg);
            }

            return back()->withErrors($errors);
        }

        try {
            $ledger->addManualStock(
                houseId: (int) $validated['house_id'],
                productId: (int) $validated['product_id'],
                variantId: (int) $validated['product_variant_id'],
                colourId: (int) $validated['colour_id'],
                qty: (int) ($validated['qty'] ?? 0),
                weight: (float) $validated['weight'],
                referenceCode: (string) ($validated['reference_code'] ?? ''),
                reason: $validated['reason'],
                actor: $request->user(),
                floor: (string) ($validated['floor'] ?? DepartmentCode::BottomFloor->value),
            );
        } catch (InvalidArgumentException $e) {
            return $this->backWithError($e->getMessage(), [], 'weight');
        }

        $houseName = House::query()->find((int) $validated['house_id'])?->name ?? 'House';

        return $this->backWithSuccess('stock.raw_added', [
            'weight' => number_format((float) $validated['weight'], 3, '.', ''),
            'qty' => (int) ($validated['qty'] ?? 0),
            'house' => $houseName,
        ]);
    }

    public function adjustRawStock(
        Request $request,
        PermissionService $permissions,
        StockLedgerService $ledger,
    ): RedirectResponse {
        $validated = $request->validate([
            'house_id' => ['required', 'integer', Rule::exists('houses', 'id')->whereNull('deleted_at')],
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'colour_id' => ['required', 'integer', 'exists:product_variant_colours,id'],
            'floor' => ['nullable', 'in:bottom_floor,top_floor,mid_floor'],
            'target_qty' => ['required', 'integer', 'min:0'],
            'target_weight' => ['required', 'numeric', 'min:0'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $this->assertCanManageRawStock($request, $permissions, (int) $validated['house_id']);

        try {
            $ledger->adjustRawStockTarget(
                houseId: (int) $validated['house_id'],
                productId: (int) $validated['product_id'],
                variantId: (int) $validated['product_variant_id'],
                colourId: (int) $validated['colour_id'],
                targetQty: (int) $validated['target_qty'],
                targetWeight: (float) $validated['target_weight'],
                reason: $validated['reason'],
                actor: $request->user(),
                floor: (string) ($validated['floor'] ?? DepartmentCode::BottomFloor->value),
            );
        } catch (InvalidArgumentException $e) {
            return $this->backWithError($e->getMessage(), [], 'target_weight');
        }

        [$productLabel, $houseLabel] = $this->resolveProductAndHouseLabels((int) $validated['product_id'], (int) $validated['house_id']);

        return $this->backWithSuccess('stock.raw_updated', [
            'product' => $productLabel,
            'house' => $houseLabel,
        ]);
    }

    public function clearRawStock(
        Request $request,
        PermissionService $permissions,
        StockLedgerService $ledger,
    ): RedirectResponse {
        $validated = $request->validate([
            'house_id' => ['required', 'integer', Rule::exists('houses', 'id')->whereNull('deleted_at')],
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'colour_id' => ['required', 'integer', 'exists:product_variant_colours,id'],
            'floor' => ['nullable', 'in:bottom_floor,top_floor,mid_floor'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $this->assertCanManageRawStock($request, $permissions, (int) $validated['house_id']);

        try {
            $ledger->clearRawStockBalance(
                houseId: (int) $validated['house_id'],
                productId: (int) $validated['product_id'],
                variantId: (int) $validated['product_variant_id'],
                colourId: (int) $validated['colour_id'],
                reason: $validated['reason'],
                actor: $request->user(),
                floor: (string) ($validated['floor'] ?? DepartmentCode::BottomFloor->value),
            );
        } catch (InvalidArgumentException $e) {
            return $this->backWithError($e->getMessage(), [], 'reason');
        }

        [$productLabel, $houseLabel] = $this->resolveProductAndHouseLabels((int) $validated['product_id'], (int) $validated['house_id']);

        return $this->backWithSuccess('stock.raw_cleared', [
            'product' => $productLabel,
            'house' => $houseLabel,
        ]);
    }

    private function assertCanManageRawStock(Request $request, PermissionService $permissions, int $houseId): void
    {
        if (! $permissions->hasPermission($request->user(), PermissionKey::ManageRawStock, $houseId)) {
            abort(403, AppMessage::get('stock.permission_denied'));
        }
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolveProductAndHouseLabels(int $productId, int $houseId): array
    {
        return [
            Product::query()->find($productId)?->name ?? 'Item',
            House::query()->find($houseId)?->name ?? 'House',
        ];
    }

    public function history(Request $request, PermissionService $permissions): Response
    {
        if (! $permissions->hasPermission($request->user(), PermissionKey::SeeStockHistory)) {
            abort(403, 'You do not have permission to view stock history.');
        }

        $houseId = $request->query('house_id') ?: $request->session()->get('selected_house_id');
        $floor = $request->query('floor');
        $productId = $request->query('product_id');
        $variantId = $request->query('variant_id');
        $colourId = $request->query('colour_id');
        $type = $request->query('type');
        $from = $request->query('from');
        $to = $request->query('to');
        $search = trim((string) $request->query('search', ''));

        $baseQuery = StockLedgerEntry::query()
            ->with(['house', 'product', 'variant', 'colour', 'actor'])
            ->when($houseId, fn ($q) => $q->where('house_id', $houseId))
            ->when($floor, fn ($q) => $q->where('floor', $floor))
            ->when($productId, fn ($q) => $q->where('product_id', $productId))
            ->when($variantId, fn ($q) => $q->where('product_variant_id', $variantId))
            ->when($colourId, fn ($q) => $q->where('colour_id', $colourId))
            ->when($type, fn ($q) => $q->where('entry_type', $type))
            ->when($from, fn ($q) => $q->whereDate('occurred_at', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('occurred_at', '<=', $to))
            ->when($search !== '', fn ($q) => $q->where(function ($sub) use ($search) {
                SqlSearch::applyLike($sub, 'reference_code', $search)
                    ->orWhereHas('product', fn ($pq) => SqlSearch::applyLike($pq, 'name', $search));
            }));

        $totalIn = round((float) (clone $baseQuery)->where('weight_delta', '>', 0)->sum('weight_delta'), 1);
        $totalOut = round(abs((float) (clone $baseQuery)->where('weight_delta', '<', 0)->sum('weight_delta')), 1);
        $balance = round($totalIn - $totalOut, 1);

        $entries = $baseQuery
            ->latest('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (StockLedgerEntry $e) => [
                'id' => $e->id,
                'date_label' => $e->occurred_at?->format('d M, g:i A'),
                'reference_code' => $e->reference_code,
                'product_label' => trim(sprintf('%s %s %s', $e->product?->name, $e->variant?->name, $e->colour?->name)),
                'house_name' => $e->house?->name,
                'entry_type' => $e->entry_type->value,
                'entry_type_label' => $e->entry_type->label(),
                'weight_delta' => round((float) $e->weight_delta, 3),
                'running_balance' => round((float) $e->running_balance_weight, 3),
                'actor_name' => $e->actor?->name,
                'reason' => $e->reason,
            ]);

        return Inertia::render('Stock/StockHistory', [
            'entries' => $entries,
            'totals' => [
                'total_in' => $totalIn,
                'total_out' => $totalOut,
                'balance' => $balance,
            ],
            'filters' => [
                'house_id' => $houseId ? (int) $houseId : null,
                'floor' => $floor,
                'product_id' => $productId ? (int) $productId : null,
                'variant_id' => $variantId ? (int) $variantId : null,
                'colour_id' => $colourId ? (int) $colourId : null,
                'type' => $type,
                'from' => $from,
                'to' => $to,
                'search' => $search,
            ],
            'filterOptions' => [
                'houses' => House::query()->orderBy('id')->get(['id', 'name']),
                'products' => Product::query()->with('variants.colours')->orderBy('name')->get(['id', 'name']),
                'floors' => array_map(fn (DepartmentCode $c) => ['value' => $c->value, 'label' => $c->label()], DepartmentCode::cases()),
                'types' => array_map(fn (LedgerEntryType $t) => ['value' => $t->value, 'label' => $t->label()], LedgerEntryType::cases()),
            ],
            'canCorrect' => $permissions->hasPermission($request->user(), PermissionKey::PostLedgerCorrection),
        ]);
    }

    public function storeCorrection(
        Request $request,
        PermissionService $permissions,
        StockLedgerService $ledger,
        ProductHierarchyValidator $hierarchy,
    ): RedirectResponse {
        if (! $permissions->hasPermission($request->user(), PermissionKey::PostLedgerCorrection)) {
            abort(403);
        }

        $validated = $request->validate([
            'house_id' => ['required', 'integer', 'exists:houses,id'],
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'colour_id' => ['required', 'integer', 'exists:product_variant_colours,id'],
            'qty_delta' => ['nullable', 'integer'],
            'weight_delta' => ['required', 'numeric'],
            'reference_code' => ['required', 'string', 'max:64'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        if ($errors = $hierarchy->validate((int) $validated['product_id'], (int) $validated['product_variant_id'], (int) $validated['colour_id'])) {
            foreach ($errors as $errMsg) {
                $this->notifyError((string) $errMsg);
            }

            return back()->withErrors($errors);
        }

        try {
            $ledger->postCorrection(
                houseId: (int) $validated['house_id'],
                productId: (int) $validated['product_id'],
                variantId: (int) $validated['product_variant_id'],
                colourId: (int) $validated['colour_id'],
                qtyDelta: (int) ($validated['qty_delta'] ?? 0),
                weightDelta: (float) $validated['weight_delta'],
                referenceCode: $validated['reference_code'],
                reason: $validated['reason'],
                actor: $request->user(),
            );
        } catch (InvalidArgumentException $e) {
            return $this->backWithError($e->getMessage(), [], 'reason');
        }

        return $this->backWithSuccess('stock.correction_appended');
    }

    public function mixBatches(Request $request): Response
    {
        $houseId = $request->query('house_id') ?: $request->session()->get('selected_house_id');
        $search = trim((string) $request->query('search', ''));
        $destinationType = $request->query('destination_type');
        $date = $request->query('date');

        $batches = MixBatch::query()
            ->with(['house', 'destinationHouse', 'targetDepartment', 'creator', 'slips.product', 'slips.variant', 'slips.colour'])
            ->when($houseId, fn ($q) => $q->where('house_id', $houseId))
            ->when($search !== '', fn ($q) => SqlSearch::applyLike($q, 'batch_number', $search))
            ->when($destinationType, fn ($q) => $q->where('destination_type', $destinationType))
            ->when($date, fn ($q) => $q->whereDate('mixed_at', $date))
            ->latest('mixed_at')
            ->paginate(12)
            ->withQueryString()
            ->through(fn (MixBatch $b) => [
                'id' => $b->id,
                'batch_number' => $b->batch_number,
                'date_label' => $b->mixed_at?->format('d M Y'),
                'slips_count' => $b->slips->count(),
                'used_weight' => round((float) $b->total_used_weight, 1),
                'output_weight' => round((float) $b->output_weight, 1),
                'wastage_weight' => round((float) $b->wastage_weight, 1),
                'wastage_percent' => round((float) $b->wastage_percent, 1),
                'sent_to' => $b->destinationHouse?->name ?? $b->targetDepartment?->name ?? 'Top floor',
                'house_name' => $b->house?->name,
                'tl_name' => $b->creator?->name,
                'qr_payload' => $b->qr_payload,
                'slips' => $b->slips->map(fn (Slip $s) => [
                    'id' => $s->id,
                    'slip_number' => $s->slip_number,
                    'product_label' => sprintf('%s · %s · %s', $s->product?->name, $s->variant?->name, $s->colour?->name),
                    'weight_used' => round((float) $s->pivot->weight_used, 3),
                ])->values()->all(),
            ]);

        return Inertia::render('Stock/MixBatches', [
            'batches' => $batches,
            'filters' => [
                'search' => $search,
                'house_id' => $houseId ? (int) $houseId : null,
                'destination_type' => $destinationType,
                'date' => $date,
            ],
            'houses' => House::query()->orderBy('id')->get(['id', 'name']),
        ]);
    }

    public function transfers(Request $request): Response
    {
        $tab = (string) $request->query('tab', 'waiting');
        $houseId = $request->session()->get('selected_house_id');

        $baseCountQuery = Transfer::query()->when($houseId, fn ($q) => $q->where(fn ($inner) => $inner->where('from_house_id', $houseId)->orWhere('to_house_id', $houseId)));
        $counts = [
            'waiting' => (clone $baseCountQuery)->where('status', TransferStatus::InTransit->value)->count(),
            'confirmed' => (clone $baseCountQuery)->whereIn('status', [TransferStatus::Confirmed->value, TransferStatus::SentToClient->value])->count(),
            'all' => (clone $baseCountQuery)->count(),
        ];

        $transfers = Transfer::query()
            ->with(['fromHouse', 'toHouse', 'client', 'deliveryPerson', 'product', 'variant', 'colour', 'creator', 'confirmer'])
            ->when($houseId, fn ($q) => $q->where(fn ($inner) => $inner->where('from_house_id', $houseId)->orWhere('to_house_id', $houseId)))
            ->when($tab === 'waiting', fn ($q) => $q->where('status', TransferStatus::InTransit->value))
            ->when($tab === 'confirmed', fn ($q) => $q->whereIn('status', [TransferStatus::Confirmed->value, TransferStatus::SentToClient->value]))
            ->latest('dispatched_at')
            ->paginate(12)
            ->withQueryString()
            ->through(fn (Transfer $t) => [
                'id' => $t->id,
                'memo_number' => $t->memo_number,
                'transfer_type' => $t->transfer_type->value,
                'title' => $t->client
                    ? "Sale: {$t->client->name}"
                    : "{$t->fromHouse?->name} to {$t->toHouse?->name}",
                'product_label' => sprintf('%s %s %s', $t->product?->name, $t->variant?->name, $t->colour?->name),
                'qty' => $t->qty,
                'weight' => round((float) $t->weight, 1),
                'delivery_person_name' => $t->deliveryPerson?->name ?? 'Unassigned',
                'vehicle_number' => $t->deliveryPerson?->vehicle_number,
                'dispatched_at_label' => $t->dispatched_at?->format('d M, g:i A'),
                'confirmed_at_label' => $t->confirmed_at?->format('d M, g:i A'),
                'confirmed_by_name' => $t->confirmer?->name,
                'created_by_name' => $t->creator?->name,
                'status' => $t->status->value,
                'status_label' => $t->status === TransferStatus::InTransit
                    ? 'Waiting '.max(1, (int) Carbon::parse($t->dispatched_at)->diffInDays(now())).' days'
                    : $t->status->label(),
            ]);

        return Inertia::render('Stock/Transfers', [
            'transfers' => $transfers,
            'counts' => $counts,
            'tab' => $tab,
        ]);
    }
}
