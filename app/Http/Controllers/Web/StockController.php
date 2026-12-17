<?php

namespace App\Http\Controllers\Web;

use App\Enums\DepartmentCode;
use App\Enums\LedgerEntryType;
use App\Enums\PermissionKey;
use App\Enums\ProductStage;
use App\Enums\ReceiptPurpose;
use App\Enums\SlipStatus;
use App\Enums\StockBucket;
use App\Enums\TransferStatus;
use App\Enums\TransferType;
use App\Exceptions\WebPagePermissionDeniedException;
use App\Http\Controllers\Controller;
use App\Models\DeliveryPerson;
use App\Models\Department;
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
use App\Models\User;
use App\Services\Auth\PermissionService;
use App\Services\Inventory\ReceiptService;
use App\Services\Inventory\StockLedgerService;
use App\Services\Inventory\TransferService;
use App\Services\Masters\ProductHierarchyValidator;
use App\Support\AppMessage;
use App\Support\SqlSearch;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class StockController extends Controller
{
    public function receipts(Request $request, PermissionService $permissions): Response
    {
        $user = $request->user();
        $houseId = $request->query('house_id') ?: $request->session()->get('selected_house_id');
        $from = $request->query('from');
        $to = $request->query('to');
        $partyId = $request->query('party_id');
        $purpose = $request->query('purpose');
        $receiptNumber = trim((string) $request->query('receipt_number', ''));
        $houseInt = $houseId ? (int) $houseId : null;

        $baseQuery = Receipt::query()
            ->with(['house', 'department', 'supplier', 'client', 'deliveryPerson', 'slips.product', 'slips.variant', 'slips.colour'])
            ->when($houseId, fn ($q) => $q->where('house_id', $houseId))
            ->when($from, fn ($q) => $q->whereDate('received_at', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('received_at', '<=', $to))
            ->when($partyId, fn ($q) => $q->where(fn ($sub) => $sub->where('supplier_id', $partyId)->orWhere('client_id', $partyId)))
            ->when($purpose, fn ($q) => $q->where('receipt_purpose', $purpose))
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
                    'department_name' => $r->department?->name ?? 'Bottom Floor',
                    'location_name' => $r->location_name,
                    'receipt_purpose' => $r->receipt_purpose?->value ?? ReceiptPurpose::Purchase->value,
                    'receipt_purpose_label' => $r->receipt_purpose?->label() ?? 'Purchase',
                    'purchase_reference' => $r->purchase_reference,
                    'is_sample' => (bool) $r->is_sample,
                    'sample_reference' => $r->sample_reference,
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
                'purpose' => $purpose,
                'receipt_number' => $receiptNumber,
            ],
            'filterOptions' => [
                'houses' => House::query()->orderBy('id')->get(['id', 'name']),
                'parties' => Party::query()->orderBy('name')->get(['id', 'name', 'type']),
                'purposes' => array_map(fn (ReceiptPurpose $p) => ['value' => $p->value, 'label' => $p->label()], ReceiptPurpose::cases()),
            ],
            'formOptions' => [
                'houses' => House::query()->where('is_active', true)->orderBy('id')->get(['id', 'name']),
                'departments' => Department::query()->where('is_active', true)->orderBy('id')->get(['id', 'name']),
                'suppliers' => Party::query()->where('type', 'supplier')->where('is_active', true)->orderBy('name')->get(['id', 'name']),
                'clients' => Party::query()->where('type', 'client')->where('is_active', true)->orderBy('name')->get(['id', 'name']),
                'deliveryPersons' => DeliveryPerson::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'vehicle_number']),
                'weighers' => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'role']),
                'products' => Product::query()
                    ->where('is_active', true)
                    ->with([
                        'variants' => fn ($vq) => $vq->where('is_active', true)
                            ->orderBy('name')
                            ->with(['colours' => fn ($cq) => $cq->where('is_active', true)->orderBy('name')]),
                    ])
                    ->orderBy('name')
                    ->get(['id', 'name', 'code']),
            ],
            'canRecordCheckIn' => $permissions->hasEffectivePermission($user, PermissionKey::RecordCheckIn, $houseInt),
            'canVerifyNow' => $permissions->hasEffectivePermission($user, PermissionKey::ApproveSlips, $houseInt),
        ]);
    }

    public function storeReceipt(
        Request $request,
        ReceiptService $receipts,
        PermissionService $permissions,
        ProductHierarchyValidator $hierarchy,
    ): RedirectResponse {
        $validated = $request->validate([
            'house_id' => ['required', 'integer', Rule::exists('houses', 'id')->whereNull('deleted_at')->where('is_active', true)],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->whereNull('deleted_at')],
            'location_name' => ['nullable', 'string', 'max:64'],
            'receipt_purpose' => ['nullable', Rule::enum(ReceiptPurpose::class)],
            'purchase_reference' => ['nullable', 'string', 'max:64'],
            'purchase_date' => ['nullable', 'date'],
            'is_sample' => ['boolean'],
            'sample_reference' => ['nullable', 'string', 'max:64'],
            'supplier_id' => ['nullable', 'integer', 'exists:parties,id'],
            'client_id' => ['nullable', 'integer', 'exists:parties,id'],
            'delivery_person_id' => ['nullable', 'integer', 'exists:delivery_persons,id'],
            'vehicle_number' => ['nullable', 'string', 'max:48'],
            'received_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'weighed_by' => ['nullable', 'integer', 'exists:users,id'],
            'verify_now' => ['boolean'],
            'slips' => ['required', 'array', 'min:1'],
            'slips.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'slips.*.product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'slips.*.colour_id' => ['required', 'integer', 'exists:product_variant_colours,id'],
            'slips.*.qty' => ['nullable', 'integer', 'min:0'],
            'slips.*.gross_weight' => ['required', 'numeric', 'gt:0'],
            'slips.*.tare_weight' => ['nullable', 'numeric', 'min:0'],
            'slips.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        if (! $permissions->hasPermission($request->user(), PermissionKey::RecordCheckIn, (int) $validated['house_id'])) {
            abort(403, 'Permission denied.');
        }

        foreach ($validated['slips'] as $idx => $slipInput) {
            if ($errors = $hierarchy->validate((int) $slipInput['product_id'], (int) $slipInput['product_variant_id'], (int) $slipInput['colour_id'])) {
                return back()->withErrors(["slips.{$idx}" => (string) reset($errors)]);
            }
        }

        $weigher = ! empty($validated['weighed_by']) ? User::query()->find((int) $validated['weighed_by']) : null;

        try {
            $receipt = $receipts->create(
                data: $validated,
                actor: $request->user(),
                verifyNow: (bool) ($validated['verify_now'] ?? false),
                weighedBy: $weigher,
            );
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            return $this->backWithError($e->getMessage(), [], 'verify_now');
        }

        return $this->backWithSuccess('stock.checkin_recorded', [
            'receipt' => $receipt->receipt_number,
            'count' => $receipt->slips->count(),
        ]);
    }

    public function rawStock(Request $request, StockLedgerService $ledger, PermissionService $permissions): Response
    {
        $houseId = $request->query('house_id') ?: $request->session()->get('selected_house_id');
        $departmentId = $request->query('department_id');
        $stockBucket = $request->query('stock_bucket');
        $productStage = $request->query('product_stage');
        $locationName = trim((string) $request->query('location_name', ''));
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
            'department_id' => $departmentId,
            'stock_bucket' => $stockBucket,
            'product_stage' => $productStage,
            'location_name' => $locationName !== '' ? $locationName : null,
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
            'canViewHistory' => $permissions->hasAnyEffectivePermission($user, [PermissionKey::SeeStockHistory, PermissionKey::PostLedgerCorrection], $houseId ? (int) $houseId : null),
            'manageableHouseIds' => $manageableHouseIds,
            'filters' => [
                'house_id' => $houseId ? (int) $houseId : null,
                'department_id' => $departmentId ? (int) $departmentId : null,
                'stock_bucket' => $stockBucket ?: null,
                'product_stage' => $productStage ?: null,
                'location_name' => $locationName ?: null,
                'product_id' => $productId ? (int) $productId : null,
                'variant_id' => $variantId ? (int) $variantId : null,
                'colour_id' => $colourId ? (int) $colourId : null,
            ],
            'filterOptions' => [
                'houses' => House::query()->orderBy('id')->get(['id', 'name']),
                'departments' => Department::query()->orderBy('id')->get(['id', 'name']),
                'buckets' => array_map(fn (StockBucket $b) => ['value' => $b->value, 'label' => $b->label()], StockBucket::cases()),
                'stages' => array_map(fn (ProductStage $s) => ['value' => $s->value, 'label' => $s->label()], ProductStage::cases()),
                'products' => Product::query()->with('variants.colours')->orderBy('name')->get(['id', 'name']),
            ],
            'formOptions' => [
                'houses' => $activeHouses->filter(fn (House $h) => in_array($h->id, $manageableHouseIds, true))->values()->all(),
                'departments' => Department::query()->where('is_active', true)->orderBy('id')->get(['id', 'name', 'code']),
                'buckets' => array_map(fn (StockBucket $b) => ['value' => $b->value, 'label' => $b->label()], StockBucket::cases()),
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
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->whereNull('deleted_at')],
            'location_name' => ['nullable', 'string', 'max:64'],
            'stock_bucket' => ['nullable', Rule::enum(StockBucket::class)],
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
                departmentId: isset($validated['department_id']) && $validated['department_id'] !== '' ? (int) $validated['department_id'] : null,
                locationName: $validated['location_name'] ?? null,
                stockBucket: (string) ($validated['stock_bucket'] ?? StockBucket::Raw->value),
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
            'department_id' => ['nullable', 'integer'],
            'location_name' => ['nullable', 'string', 'max:64'],
            'stock_bucket' => ['nullable', Rule::enum(StockBucket::class)],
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
                departmentId: isset($validated['department_id']) && $validated['department_id'] !== '' ? (int) $validated['department_id'] : null,
                locationName: $validated['location_name'] ?? null,
                stockBucket: (string) ($validated['stock_bucket'] ?? StockBucket::Raw->value),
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
            'department_id' => ['nullable', 'integer'],
            'location_name' => ['nullable', 'string', 'max:64'],
            'stock_bucket' => ['nullable', Rule::enum(StockBucket::class)],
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
                departmentId: isset($validated['department_id']) && $validated['department_id'] !== '' ? (int) $validated['department_id'] : null,
                locationName: $validated['location_name'] ?? null,
                stockBucket: (string) ($validated['stock_bucket'] ?? StockBucket::Raw->value),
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
        $houseId = $request->query('house_id') ?: $request->session()->get('selected_house_id');
        $houseInt = $houseId ? (int) $houseId : null;
        if (! $permissions->hasAnyEffectivePermission($request->user(), [PermissionKey::SeeStockHistory, PermissionKey::PostLedgerCorrection], $houseInt)) {
            throw new WebPagePermissionDeniedException('You do not have permission to view stock history.');
        }

        $floor = $request->query('floor');
        $departmentId = $request->query('department_id');
        $stockBucket = $request->query('stock_bucket');
        $productId = $request->query('product_id');
        $variantId = $request->query('variant_id');
        $colourId = $request->query('colour_id');
        $type = $request->query('type');
        $from = $request->query('from');
        $to = $request->query('to');
        $search = trim((string) $request->query('search', ''));

        $baseQuery = StockLedgerEntry::query()
            ->with(['house', 'department', 'product', 'variant', 'colour', 'actor'])
            ->when($houseId, fn ($q) => $q->where('house_id', $houseId))
            ->when($floor, fn ($q) => $q->where('floor', $floor))
            ->when($departmentId, fn ($q) => $q->where('department_id', $departmentId))
            ->when($stockBucket, fn ($q) => $q->where('stock_bucket', $stockBucket))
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
                'department_name' => $e->department?->name ?? DepartmentCode::tryFrom((string) $e->floor)?->label(),
                'location_name' => $e->location_name,
                'stock_bucket' => $e->stock_bucket?->value ?? StockBucket::Raw->value,
                'stock_bucket_label' => $e->stock_bucket?->label() ?? 'Raw Stock',
                'entry_type' => $e->entry_type->value,
                'entry_type_label' => $e->entry_type->label(),
                'qty_delta' => $e->qty_delta,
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
                'department_id' => $departmentId ? (int) $departmentId : null,
                'stock_bucket' => $stockBucket ?: null,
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
                'departments' => Department::query()->orderBy('id')->get(['id', 'name']),
                'buckets' => array_map(fn (StockBucket $b) => ['value' => $b->value, 'label' => $b->label()], StockBucket::cases()),
                'products' => Product::query()->with('variants.colours')->orderBy('name')->get(['id', 'name']),
                'floors' => array_map(fn (DepartmentCode $c) => ['value' => $c->value, 'label' => $c->label()], DepartmentCode::cases()),
                'types' => array_map(fn (LedgerEntryType $t) => ['value' => $t->value, 'label' => $t->label()], LedgerEntryType::cases()),
            ],
            'canCorrect' => $permissions->hasEffectivePermission($request->user(), PermissionKey::PostLedgerCorrection, $houseInt),
        ]);
    }

    public function storeCorrection(
        Request $request,
        PermissionService $permissions,
        StockLedgerService $ledger,
        ProductHierarchyValidator $hierarchy,
    ): RedirectResponse {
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

        if (! $permissions->hasPermission($request->user(), PermissionKey::PostLedgerCorrection, (int) $validated['house_id'])) {
            abort(403);
        }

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

    public function transfers(Request $request, PermissionService $permissions): Response
    {
        $user = $request->user();
        $tab = (string) $request->query('tab', 'waiting');
        $houseId = $request->session()->get('selected_house_id');
        $houseInt = $houseId ? (int) $houseId : null;

        $baseCountQuery = Transfer::query()->when($houseId, fn ($q) => $q->where(fn ($inner) => $inner->where('from_house_id', $houseId)->orWhere('to_house_id', $houseId)));
        $counts = [
            'waiting' => (clone $baseCountQuery)->where('status', TransferStatus::InTransit->value)->count(),
            'confirmed' => (clone $baseCountQuery)->whereIn('status', [TransferStatus::Confirmed->value, TransferStatus::SentToClient->value])->count(),
            'all' => (clone $baseCountQuery)->count(),
        ];

        $transfers = Transfer::query()
            ->with(['fromHouse', 'toHouse', 'fromDepartment', 'toDepartment', 'client', 'deliveryPerson', 'product', 'variant', 'colour', 'creator', 'confirmer'])
            ->when($houseId, fn ($q) => $q->where(fn ($inner) => $inner->where('from_house_id', $houseId)->orWhere('to_house_id', $houseId)))
            ->when($tab === 'waiting', fn ($q) => $q->where('status', TransferStatus::InTransit->value))
            ->when($tab === 'confirmed', fn ($q) => $q->whereIn('status', [TransferStatus::Confirmed->value, TransferStatus::SentToClient->value]))
            ->latest('dispatched_at')
            ->paginate(12)
            ->withQueryString()
            ->through(function (Transfer $t) use ($user, $permissions): array {
                $recipientName = $t->client?->name ?? $t->external_recipient_name;
                $title = match ($t->transfer_type) {
                    TransferType::ClientSale => 'Sale: '.($recipientName ?: 'Client'),
                    TransferType::ClientSample => 'Sample: '.($recipientName ?: 'Client'),
                    TransferType::DepartmentTransfer => trim(sprintf('%s (%s) to %s', $t->fromHouse?->name, $t->fromDepartment?->name ?? 'Floor', $t->toDepartment?->name ?? 'Department')),
                    TransferType::HouseTransfer => trim(sprintf('%s to %s%s', $t->fromHouse?->name, $t->toHouse?->name, $t->toDepartment ? ' ('.$t->toDepartment->name.')' : '')),
                };

                $canConfirm = $t->status === TransferStatus::InTransit
                    && $t->to_house_id !== null
                    && $permissions->hasPermission($user, PermissionKey::ConfirmTransfersWeb, $t->to_house_id);

                return [
                    'id' => $t->id,
                    'memo_number' => $t->memo_number,
                    'transfer_type' => $t->transfer_type->value,
                    'transfer_type_label' => $t->transfer_type->label(),
                    'title' => $title,
                    'from_department_name' => $t->fromDepartment?->name,
                    'to_department_name' => $t->toDepartment?->name,
                    'from_location' => $t->from_location,
                    'to_location' => $t->to_location,
                    'stock_bucket' => $t->stock_bucket?->value ?? StockBucket::Raw->value,
                    'stock_bucket_label' => $t->stock_bucket?->label() ?? 'Raw Stock',
                    'is_sample' => (bool) $t->is_sample,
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
                    'can_confirm' => $canConfirm,
                ];
            });

        return Inertia::render('Stock/Transfers', [
            'transfers' => $transfers,
            'counts' => $counts,
            'tab' => $tab,
            'canRecordCheckOut' => $permissions->hasEffectivePermission($user, PermissionKey::RecordCheckOut, $houseInt),
            'formOptions' => [
                'houses' => House::query()->where('is_active', true)->orderBy('id')->get(['id', 'name']),
                'departments' => Department::query()->where('is_active', true)->orderBy('id')->get(['id', 'name']),
                'clients' => Party::query()->where('type', 'client')->where('is_active', true)->orderBy('name')->get(['id', 'name']),
                'deliveryPersons' => DeliveryPerson::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'vehicle_number']),
                'buckets' => array_map(fn (StockBucket $b) => ['value' => $b->value, 'label' => $b->label()], StockBucket::cases()),
                'transferTypes' => array_map(fn (TransferType $t) => ['value' => $t->value, 'label' => $t->label()], TransferType::cases()),
                'products' => Product::query()
                    ->where('is_active', true)
                    ->with([
                        'variants' => fn ($vq) => $vq->where('is_active', true)
                            ->orderBy('name')
                            ->with(['colours' => fn ($cq) => $cq->where('is_active', true)->orderBy('name')]),
                    ])
                    ->orderBy('name')
                    ->get(['id', 'name', 'code']),
            ],
        ]);
    }

    public function storeTransfer(
        Request $request,
        TransferService $service,
        ProductHierarchyValidator $hierarchy,
        PermissionService $permissions,
    ): RedirectResponse {
        $validated = $request->validate([
            'transfer_type' => ['required', Rule::enum(TransferType::class)],
            'from_house_id' => ['required', 'integer', Rule::exists('houses', 'id')->whereNull('deleted_at')->where('is_active', true)],
            'from_department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->whereNull('deleted_at')],
            'to_house_id' => ['nullable', 'integer', Rule::exists('houses', 'id')->whereNull('deleted_at')],
            'to_department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->whereNull('deleted_at')],
            'from_location' => ['nullable', 'string', 'max:64'],
            'to_location' => ['nullable', 'string', 'max:64'],
            'stock_bucket' => ['nullable', Rule::enum(StockBucket::class)],
            'is_sample' => ['boolean'],
            'client_id' => ['nullable', 'integer', 'exists:parties,id'],
            'external_recipient_name' => ['nullable', 'string', 'max:120'],
            'delivery_person_id' => ['nullable', 'integer', 'exists:delivery_persons,id'],
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'colour_id' => ['required', 'integer', 'exists:product_variant_colours,id'],
            'qty' => ['nullable', 'integer', 'min:0'],
            'weight' => ['required', 'numeric', 'gt:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if (! $permissions->hasPermission($request->user(), PermissionKey::RecordCheckOut, (int) $validated['from_house_id'])) {
            abort(403, 'Permission denied.');
        }

        if ($errors = $hierarchy->validate((int) $validated['product_id'], (int) $validated['product_variant_id'], (int) $validated['colour_id'])) {
            return back()->withErrors($errors);
        }

        try {
            $transfer = $service->create($validated, $request->user());
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            return $this->backWithError($e->getMessage(), [], 'weight');
        }

        return $this->backWithSuccess('stock.checkout_recorded', ['memo' => $transfer->memo_number]);
    }

    public function confirmTransfer(
        Request $request,
        Transfer $transfer,
        TransferService $service,
        PermissionService $permissions,
    ): RedirectResponse {
        if (! $transfer->to_house_id || ! $permissions->hasPermission($request->user(), PermissionKey::ConfirmTransfersWeb, $transfer->to_house_id)) {
            abort(403, 'Permission denied.');
        }

        try {
            $confirmed = $service->confirm($transfer, $request->user());
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            return $this->backWithError($e->getMessage());
        }

        return $this->backWithSuccess('stock.transfer_confirmed', ['memo' => $confirmed->memo_number]);
    }
}
