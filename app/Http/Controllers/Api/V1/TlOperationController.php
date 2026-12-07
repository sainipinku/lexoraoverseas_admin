<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\SlipStatus;
use App\Enums\TransferStatus;
use App\Http\Controllers\Controller;
use App\Models\DeliveryPerson;
use App\Models\MixBatch;
use App\Models\Party;
use App\Models\Product;
use App\Models\Receipt;
use App\Models\Slip;
use App\Models\Transfer;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PermissionService;
use App\Services\Cache\StockDeskCacheService;
use App\Services\Inventory\MixBatchService;
use App\Services\Inventory\TransferService;
use App\Services\Masters\ProductHierarchyValidator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class TlOperationController extends Controller
{
    public function bootstrap(Request $request, PermissionService $permissions, StockDeskCacheService $cache): JsonResponse
    {
        $user = $request->user();
        $houseIds = $permissions->accessibleHouseIds($user);

        $masters = $cache->remember('masters', 'tl_bootstrap_catalog_v2', 300, fn (): array => [
            'products' => Product::query()->with(['variants.colours'])->where('is_active', true)->orderBy('name')->get()->toArray(),
            'parties' => Party::query()->where('is_active', true)->orderBy('name')->get(['id', 'type', 'name', 'city'])->toArray(),
            'delivery_persons' => DeliveryPerson::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'vehicle_number'])->toArray(),
        ]);

        $inboundTransfers = Transfer::query()
            ->with(['fromHouse:id,name', 'product:id,name', 'variant:id,name', 'colour:id,name'])
            ->whereIn('to_house_id', $houseIds)
            ->where('status', TransferStatus::InTransit->value)
            ->latest('dispatched_at')
            ->get();

        $mixableSlips = Slip::query()
            ->with(['product:id,name', 'variant:id,name', 'colour:id,name'])
            ->whereIn('house_id', $houseIds)
            ->whereRaw('approved_weight > consumed_weight')
            ->orderBy('created_at')
            ->get();

        return response()->json([
            'houses' => $user->houses()->where('is_active', true)->get(['houses.id', 'houses.name', 'houses.code']),
            ...$masters,
            'inbound_transfers' => $inboundTransfers,
            'mixable_slips' => $mixableSlips,
        ]);
    }

    public function receiptsIndex(Request $request, PermissionService $permissions): JsonResponse
    {
        $houseIds = $permissions->accessibleHouseIds($request->user());

        $receipts = Receipt::query()
            ->with(['house:id,name', 'supplier:id,name', 'slips'])
            ->whereIn('house_id', $houseIds)
            ->latest('received_at')
            ->paginate(20);

        return response()->json($receipts);
    }

    public function receiptsStore(
        Request $request,
        PermissionService $permissions,
        AuditLogger $audit,
        StockDeskCacheService $cache,
        ProductHierarchyValidator $hierarchy,
    ): JsonResponse {
        $validated = $request->validate([
            'house_id' => ['required', 'integer', 'exists:houses,id'],
            'supplier_id' => ['nullable', 'integer', 'exists:parties,id'],
            'client_id' => ['nullable', 'integer', 'exists:parties,id'],
            'delivery_person_id' => ['nullable', 'integer', 'exists:delivery_persons,id'],
            'vehicle_number' => ['nullable', 'string', 'max:48'],
            'received_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['nullable', 'string', 'max:96'],
            'slips' => ['required', 'array', 'min:1'],
            'slips.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'slips.*.product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'slips.*.colour_id' => ['required', 'integer', 'exists:product_variant_colours,id'],
            'slips.*.qty' => ['nullable', 'integer', 'min:0'],
            'slips.*.gross_weight' => ['required', 'numeric', 'gt:0'],
            'slips.*.tare_weight' => ['nullable', 'numeric', 'min:0'],
            'slips.*.notes' => ['nullable', 'string', 'max:500'],
            'slips.*.idempotency_key' => ['nullable', 'string', 'max:96'],
        ]);

        foreach ($validated['slips'] as $index => $slipInput) {
            if ($errors = $hierarchy->validate((int) $slipInput['product_id'], (int) $slipInput['product_variant_id'], (int) $slipInput['colour_id'])) {
                return response()->json([
                    'message' => reset($errors),
                    'errors' => ["slips.{$index}" => array_values($errors)],
                ], 422);
            }
        }

        $user = $request->user();
        $houseId = (int) $validated['house_id'];
        if (! $permissions->canAccessHouse($user, $houseId)) {
            return response()->json(['message' => 'You are not assigned to this house.'], 403);
        }

        if (! empty($validated['idempotency_key'])) {
            $existing = Receipt::query()
                ->with('slips')
                ->where('created_by', $user->id)
                ->where('idempotency_key', $validated['idempotency_key'])
                ->first();
            if ($existing) {
                return response()->json(['receipt' => $existing, 'slips' => $existing->slips], 200);
            }
        }

        $receipt = DB::transaction(function () use ($validated, $user, $houseId, $audit): Receipt {
            $nextReceiptSeq = (Receipt::query()->max('id') ?? 0) + 231;
            while (Receipt::query()->where('receipt_number', 'R-'.str_pad((string) $nextReceiptSeq, 4, '0', STR_PAD_LEFT))->exists()) {
                $nextReceiptSeq++;
            }
            $receiptNumber = 'R-'.str_pad((string) $nextReceiptSeq, 4, '0', STR_PAD_LEFT);

            $receipt = Receipt::query()->create([
                'receipt_number' => $receiptNumber,
                'house_id' => $houseId,
                'supplier_id' => $validated['supplier_id'] ?? null,
                'client_id' => $validated['client_id'] ?? null,
                'delivery_person_id' => $validated['delivery_person_id'] ?? null,
                'vehicle_number' => $validated['vehicle_number'] ?? null,
                'received_at' => $validated['received_at'] ?? now(),
                'created_by' => $user->id,
                'notes' => $validated['notes'] ?? null,
                'idempotency_key' => $validated['idempotency_key'] ?? null,
            ]);

            foreach ($validated['slips'] as $slipData) {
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
                    'product_id' => $slipData['product_id'],
                    'product_variant_id' => $slipData['product_variant_id'],
                    'colour_id' => $slipData['colour_id'],
                    'qty' => (int) ($slipData['qty'] ?? 0),
                    'gross_weight' => $gross,
                    'tare_weight' => $tare,
                    'net_weight' => $net,
                    'status' => SlipStatus::Pending,
                    'qr_payload' => 'SD-SLIP:'.$slipNumber,
                    'created_by' => $user->id,
                    'notes' => $slipData['notes'] ?? null,
                    'idempotency_key' => $slipData['idempotency_key'] ?? null,
                ]);

                $audit->log(
                    actor: $user,
                    action: 'weighed_slip',
                    recordType: 'slip',
                    recordId: $slip->id,
                    recordLabel: 'Slip #'.$slip->slip_number,
                    summary: sprintf('%s weighed Slip #%s (%.3f kg)', $user->name, $slip->slip_number, $net),
                    afterValues: ['status' => SlipStatus::Pending->value, 'net_weight' => number_format($net, 3, '.', '').' kg'],
                    houseId: $houseId,
                );
            }

            return $receipt->load('slips');
        });

        $cache->invalidateMany(['inbox', 'dashboard']);

        return response()->json([
            'receipt' => $receipt,
            'slips' => $receipt->slips,
        ], 201);
    }

    public function scanSlip(Request $request, string $slipNumber, PermissionService $permissions): JsonResponse
    {
        $clean = str_replace('SD-SLIP:', '', ltrim($slipNumber, '#'));
        $houseIds = $permissions->accessibleHouseIds($request->user());

        $slip = Slip::query()
            ->with(['house:id,name', 'product:id,name,code', 'variant:id,name', 'colour:id,name'])
            ->whereIn('house_id', $houseIds)
            ->where('slip_number', $clean)
            ->firstOrFail();

        return response()->json([
            'slip' => $slip,
            'available_approved_weight' => $slip->availableApprovedWeight(),
        ]);
    }

    public function mixBatchesIndex(Request $request, PermissionService $permissions): JsonResponse
    {
        $houseIds = $permissions->accessibleHouseIds($request->user());

        $batches = MixBatch::query()
            ->with(['house:id,name', 'slips:id,slip_number'])
            ->whereIn('house_id', $houseIds)
            ->latest('mixed_at')
            ->paginate(20);

        return response()->json($batches);
    }

    public function mixBatchesStore(Request $request, MixBatchService $service): JsonResponse
    {
        $validated = $request->validate([
            'house_id' => ['required', 'integer', 'exists:houses,id'],
            'destination_type' => ['required', 'in:top_floor,house'],
            'destination_house_id' => ['nullable', 'integer', 'exists:houses,id'],
            'target_department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'output_weight' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['nullable', 'string', 'max:96'],
            'slips' => ['required', 'array', 'min:1'],
            'slips.*.slip_id' => ['required', 'integer', 'exists:slips,id'],
            'slips.*.weight_used' => ['required', 'numeric', 'gt:0'],
            'slips.*.qty_used' => ['nullable', 'integer', 'min:0'],
        ]);

        try {
            $batch = $service->create($validated, $request->user());
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['batch' => $batch], 201);
    }

    public function transfersIndex(Request $request, PermissionService $permissions): JsonResponse
    {
        $houseIds = $permissions->accessibleHouseIds($request->user());

        $transfers = Transfer::query()
            ->with(['fromHouse:id,name', 'toHouse:id,name', 'client:id,name', 'product:id,name'])
            ->where(fn ($q) => $q->whereIn('from_house_id', $houseIds)->orWhereIn('to_house_id', $houseIds))
            ->latest('dispatched_at')
            ->paginate(20);

        return response()->json($transfers);
    }

    public function transfersStore(Request $request, TransferService $service, ProductHierarchyValidator $hierarchy): JsonResponse
    {
        $validated = $request->validate([
            'transfer_type' => ['required', 'in:house_transfer,client_sale'],
            'from_house_id' => ['required', 'integer', 'exists:houses,id'],
            'to_house_id' => ['nullable', 'integer', 'exists:houses,id'],
            'client_id' => ['nullable', 'integer', 'exists:parties,id'],
            'delivery_person_id' => ['nullable', 'integer', 'exists:delivery_persons,id'],
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'colour_id' => ['required', 'integer', 'exists:product_variant_colours,id'],
            'qty' => ['nullable', 'integer', 'min:0'],
            'weight' => ['required', 'numeric', 'gt:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['nullable', 'string', 'max:96'],
        ]);

        if ($errors = $hierarchy->validate((int) $validated['product_id'], (int) $validated['product_variant_id'], (int) $validated['colour_id'])) {
            return response()->json(['message' => reset($errors), 'errors' => $errors], 422);
        }

        try {
            $transfer = $service->create($validated, $request->user());
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['transfer' => $transfer], 201);
    }

    public function confirmTransfer(Request $request, Transfer $transfer, TransferService $service): JsonResponse
    {
        try {
            $confirmed = $service->confirm($transfer, $request->user());
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['transfer' => $confirmed]);
    }
}
