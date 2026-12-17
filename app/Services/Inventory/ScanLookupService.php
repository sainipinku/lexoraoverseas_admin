<?php

namespace App\Services\Inventory;

use App\Models\CuttingTask;
use App\Models\MixBatch;
use App\Models\Product;
use App\Models\ProductVariantColour;
use App\Models\Receipt;
use App\Models\Slip;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Auth\PermissionService;

class ScanLookupService
{
    public function __construct(
        private readonly PermissionService $permissions,
        private readonly StockLedgerService $ledger,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function resolve(string $rawQuery, User $actor): array
    {
        $query = trim($rawQuery);
        if ($query === '') {
            return ['type' => 'not_found', 'query' => $query];
        }

        $normalizedUpper = strtoupper($query);
        $accessibleHouses = $actor->isSuperAdmin() || $actor->role->isWebRole()
            ? null
            : $this->permissions->accessibleHouseIds($actor);

        // 1. Variant-Colour SKU code match
        $colourMatch = ProductVariantColour::query()
            ->with(['variant.product.components.componentProduct', 'variant.product.components.componentVariant', 'variant.product.components.componentColour'])
            ->whereRaw('UPPER(sku_code) = ?', [$normalizedUpper])
            ->first();

        if ($colourMatch && $colourMatch->variant?->product) {
            return $this->formatProductResponse('sku', $colourMatch->variant->product, $colourMatch, $accessibleHouses);
        }

        // 2. Product agreed_identifier or code match
        $productMatch = Product::query()
            ->with(['variants.colours', 'components.componentProduct', 'components.componentVariant', 'components.componentColour'])
            ->where(function ($q) use ($normalizedUpper): void {
                $q->whereRaw('UPPER(agreed_identifier) = ?', [$normalizedUpper])
                    ->orWhereRaw('UPPER(code) = ?', [$normalizedUpper]);
            })
            ->first();

        if ($productMatch) {
            return $this->formatProductResponse('product', $productMatch, null, $accessibleHouses);
        }

        // 3. Slip QR / number
        $slipClean = ltrim(str_replace('SD-SLIP:', '', $normalizedUpper), '#');
        $slip = Slip::query()
            ->with(['house:id,name', 'department:id,name', 'product:id,name,code', 'variant:id,name', 'colour:id,name'])
            ->when($accessibleHouses !== null, fn ($q) => $q->whereIn('house_id', $accessibleHouses))
            ->where(fn ($q) => $q->where('slip_number', $slipClean)->orWhere('qr_payload', $query))
            ->first();

        if ($slip) {
            return [
                'type' => 'slip',
                'query' => $query,
                'redirect_url' => "/approvals/slips/{$slip->id}",
                'slip' => [
                    'id' => $slip->id,
                    'slip_number' => $slip->slip_number,
                    'status' => $slip->status->value,
                    'status_label' => $slip->status->label(),
                    'house_name' => $slip->house?->name,
                    'department_name' => $slip->department?->name,
                    'product_label' => trim(sprintf('%s · %s · %s', $slip->product?->name, $slip->variant?->name, $slip->colour?->name)),
                    'net_weight' => round((float) $slip->net_weight, 3),
                    'approved_weight' => round((float) $slip->approved_weight, 3),
                    'available_approved_weight' => $slip->availableApprovedWeight(),
                ],
            ];
        }

        // 4. Cutting task QR / number
        $cutClean = str_replace('SD-CUT:', '', $normalizedUpper);
        $cuttingTask = CuttingTask::query()
            ->with(['house:id,name', 'department:id,name', 'machine:id,name,code', 'outputProduct:id,name'])
            ->when($accessibleHouses !== null, fn ($q) => $q->whereIn('house_id', $accessibleHouses))
            ->where(fn ($q) => $q->whereRaw('UPPER(task_number) = ?', [$cutClean])->orWhere('qr_payload', $query))
            ->first();

        if ($cuttingTask) {
            return [
                'type' => 'cutting_task',
                'query' => $query,
                'redirect_url' => '/stock/cutting?search='.urlencode($cuttingTask->task_number),
                'cutting_task' => [
                    'id' => $cuttingTask->id,
                    'task_number' => $cuttingTask->task_number,
                    'status' => $cuttingTask->status->value,
                    'status_label' => $cuttingTask->status->label(),
                    'machine_name' => $cuttingTask->machine?->name,
                    'house_name' => $cuttingTask->house?->name,
                    'department_name' => $cuttingTask->department?->name,
                    'output_product' => $cuttingTask->outputProduct?->name,
                    'output_weight' => round((float) $cuttingTask->output_weight, 3),
                    'wastage_weight' => round((float) $cuttingTask->wastage_weight, 3),
                    'transferred_to_house_work' => $cuttingTask->transferred_to_house_work,
                ],
            ];
        }

        // 5. Mix Batch QR / number
        $batchClean = str_replace('SD-BATCH:', '', $normalizedUpper);
        $batch = MixBatch::query()
            ->with('house:id,name')
            ->when($accessibleHouses !== null, fn ($q) => $q->whereIn('house_id', $accessibleHouses))
            ->where(fn ($q) => $q->whereRaw('UPPER(batch_number) = ?', [$batchClean])->orWhere('qr_payload', $query))
            ->first();

        if ($batch) {
            return [
                'type' => 'mix_batch',
                'query' => $query,
                'redirect_url' => '/stock/mix-batches?search='.urlencode($batch->batch_number),
                'mix_batch' => [
                    'id' => $batch->id,
                    'batch_number' => $batch->batch_number,
                    'house_name' => $batch->house?->name,
                    'output_weight' => round((float) $batch->output_weight, 3),
                    'wastage_weight' => round((float) $batch->wastage_weight, 3),
                ],
            ];
        }

        // 6. Transfer Memo or Receipt number
        $transfer = Transfer::query()
            ->with(['fromHouse:id,name', 'toHouse:id,name', 'client:id,name'])
            ->when($accessibleHouses !== null, fn ($q) => $q->where(fn ($inner) => $inner->whereIn('from_house_id', $accessibleHouses)->orWhereIn('to_house_id', $accessibleHouses)))
            ->whereRaw('UPPER(memo_number) = ?', [$normalizedUpper])
            ->first();

        if ($transfer) {
            return [
                'type' => 'transfer',
                'query' => $query,
                'redirect_url' => '/stock/transfers?tab=all',
                'transfer' => [
                    'id' => $transfer->id,
                    'memo_number' => $transfer->memo_number,
                    'status' => $transfer->status->value,
                    'status_label' => $transfer->status->label(),
                    'weight' => round((float) $transfer->weight, 3),
                ],
            ];
        }

        $receipt = Receipt::query()
            ->with('house:id,name')
            ->when($accessibleHouses !== null, fn ($q) => $q->whereIn('house_id', $accessibleHouses))
            ->whereRaw('UPPER(receipt_number) = ?', [$normalizedUpper])
            ->first();

        if ($receipt) {
            return [
                'type' => 'receipt',
                'query' => $query,
                'redirect_url' => '/stock/receipts?receipt_number='.urlencode($receipt->receipt_number),
                'receipt' => [
                    'id' => $receipt->id,
                    'receipt_number' => $receipt->receipt_number,
                    'house_name' => $receipt->house?->name,
                ],
            ];
        }

        return ['type' => 'not_found', 'query' => $query];
    }

    /**
     * @param  ?array<int, int>  $accessibleHouses
     * @return array<string, mixed>
     */
    private function formatProductResponse(string $type, Product $product, ?ProductVariantColour $matchedColour, ?array $accessibleHouses): array
    {
        $stockRows = $this->ledger->rawStockBreakdown([
            'product_id' => $product->id,
            'colour_id' => $matchedColour?->id,
        ]);

        if ($accessibleHouses !== null) {
            $stockRows = $stockRows->filter(fn (array $row) => in_array($row['house_id'], $accessibleHouses, true))->values();
        }

        $totalWeight = round((float) $stockRows->sum('weight'), 3);
        $totalQty = (int) $stockRows->sum('qty');

        return [
            'type' => $type,
            'redirect_url' => '/masters/products?search='.urlencode($product->code),
            'product' => [
                'id' => $product->id,
                'code' => $product->code,
                'agreed_identifier' => $product->agreed_identifier,
                'name' => $product->name,
                'product_stage' => $product->product_stage?->value ?? 'raw_material',
                'product_stage_label' => $product->product_stage?->label() ?? 'Raw Material',
                'counting_unit' => $product->counting_unit,
                'cost_rate' => number_format((float) $product->cost_rate, 2, '.', ''),
            ],
            'matched_colour' => $matchedColour ? [
                'id' => $matchedColour->id,
                'variant_name' => $matchedColour->variant?->name,
                'name' => $matchedColour->name,
                'sku_code' => $matchedColour->sku_code,
                'cost_rate' => number_format((float) ($matchedColour->cost_rate ?? $product->cost_rate ?? 0), 2, '.', ''),
            ] : null,
            'components' => $product->components->map(fn ($c) => [
                'id' => $c->id,
                'component_name' => $c->componentProduct?->name,
                'component_code' => $c->componentProduct?->code,
                'variant_name' => $c->componentVariant?->name,
                'colour_name' => $c->componentColour?->name,
                'required_qty' => (float) $c->required_qty,
                'required_weight' => (float) $c->required_weight,
            ])->values()->all(),
            'stock_total_qty' => $totalQty,
            'stock_total_weight' => $totalWeight,
            'stock_rows' => $stockRows->values()->all(),
        ];
    }
}
