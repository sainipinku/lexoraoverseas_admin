<?php

namespace App\Services\Inventory;

use App\Enums\DepartmentCode;
use App\Enums\LedgerEntryType;
use App\Models\House;
use App\Models\Slip;
use App\Models\StockLedgerEntry;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Cache\StockDeskCacheService;
use App\Support\AppMessage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StockLedgerService
{
    public function __construct(
        private readonly StockDeskCacheService $cache,
        private readonly AuditLogger $audit,
    ) {}

    public function append(
        int $houseId,
        int $productId,
        int $variantId,
        int $colourId,
        LedgerEntryType $type,
        int $qtyDelta,
        float $weightDelta,
        string $referenceType,
        int $referenceId,
        string $referenceCode,
        User $actor,
        ?string $reason = null,
        string $floor = DepartmentCode::BottomFloor->value,
    ): StockLedgerEntry {
        $entry = DB::transaction(function () use (
            $houseId,
            $productId,
            $variantId,
            $colourId,
            $type,
            $qtyDelta,
            $weightDelta,
            $referenceType,
            $referenceId,
            $referenceCode,
            $actor,
            $reason,
            $floor
        ): StockLedgerEntry {
            House::query()->whereKey($houseId)->lockForUpdate()->first();

            return $this->createLockedEntry(
                houseId: $houseId,
                productId: $productId,
                variantId: $variantId,
                colourId: $colourId,
                type: $type,
                qtyDelta: $qtyDelta,
                weightDelta: $weightDelta,
                referenceType: $referenceType,
                referenceId: $referenceId,
                referenceCode: $referenceCode,
                actor: $actor,
                reason: $reason,
                floor: $floor,
            );
        });

        $this->cache->invalidateMany(['stock', 'dashboard']);

        return $entry;
    }

    public function postCorrection(
        int $houseId,
        int $productId,
        int $variantId,
        int $colourId,
        int $qtyDelta,
        float $weightDelta,
        string $referenceCode,
        string $reason,
        User $actor,
        string $floor = DepartmentCode::BottomFloor->value,
    ): StockLedgerEntry {
        $trimmedReason = $this->requireManualReason($reason);

        if (abs($weightDelta) < 0.001 && $qtyDelta === 0) {
            throw new InvalidArgumentException(AppMessage::get('stock.zero_delta'));
        }

        $current = $this->currentRawStockWeight($houseId, $productId, $variantId, $colourId);
        if ($current + $weightDelta < -0.001) {
            throw new InvalidArgumentException(AppMessage::get('stock.negative_balance'));
        }

        $entry = $this->append(
            houseId: $houseId,
            productId: $productId,
            variantId: $variantId,
            colourId: $colourId,
            type: LedgerEntryType::Correction,
            qtyDelta: $qtyDelta,
            weightDelta: $weightDelta,
            referenceType: 'correction',
            referenceId: 0,
            referenceCode: $referenceCode,
            actor: $actor,
            reason: $trimmedReason,
            floor: $floor,
        );

        $this->audit->log(
            actor: $actor,
            action: 'ledger_correction',
            recordType: 'stock_ledger',
            recordId: $entry->id,
            recordLabel: $referenceCode,
            summary: sprintf('%s posted ledger correction (%+.3f kg) on %s', $actor->name, $weightDelta, $referenceCode),
            beforeValues: ['raw_weight' => number_format($current, 3, '.', '').' kg'],
            afterValues: [
                'raw_weight' => number_format(round($current + $weightDelta, 3), 3, '.', '').' kg',
                'reason' => $trimmedReason,
            ],
            houseId: $houseId,
        );

        return $entry;
    }

    public function addManualStock(
        int $houseId,
        int $productId,
        int $variantId,
        int $colourId,
        int $qty,
        float $weight,
        string $referenceCode,
        string $reason,
        User $actor,
        string $floor = DepartmentCode::BottomFloor->value,
    ): StockLedgerEntry {
        $trimmedReason = $this->requireManualReason($reason);
        $roundedWeight = round($weight, 3);

        if ($qty < 0 || $roundedWeight < 0 || ($roundedWeight < 0.001 && $qty === 0)) {
            throw new InvalidArgumentException(AppMessage::get('stock.add_positive_required'));
        }

        $entry = DB::transaction(function () use (
            $houseId,
            $productId,
            $variantId,
            $colourId,
            $qty,
            $roundedWeight,
            $referenceCode,
            $trimmedReason,
            $actor,
            $floor
        ): StockLedgerEntry {
            House::query()->whereKey($houseId)->lockForUpdate()->firstOrFail();

            $code = trim($referenceCode);
            if ($code === '') {
                $code = 'MAN-'.str_pad((string) ((StockLedgerEntry::query()->max('id') ?? 0) + 1), 4, '0', STR_PAD_LEFT);
            }

            $entry = $this->createLockedEntry(
                houseId: $houseId,
                productId: $productId,
                variantId: $variantId,
                colourId: $colourId,
                type: LedgerEntryType::In,
                qtyDelta: $qty,
                weightDelta: $roundedWeight,
                referenceType: 'manual_stock',
                referenceId: 0,
                referenceCode: $code,
                actor: $actor,
                reason: $trimmedReason,
                floor: $floor,
            );

            $this->audit->log(
                actor: $actor,
                action: 'manual_raw_stock_add',
                recordType: 'stock_ledger',
                recordId: $entry->id,
                recordLabel: $code,
                summary: sprintf('%s added %s kg (%d units) manually (%s)', $actor->name, number_format($roundedWeight, 3, '.', ''), $qty, $code),
                afterValues: [
                    'qty_delta' => $qty,
                    'weight_delta' => number_format($roundedWeight, 3, '.', '').' kg',
                    'reason' => $trimmedReason,
                ],
                houseId: $houseId,
            );

            return $entry;
        });

        $this->cache->invalidateMany(['stock', 'dashboard']);

        return $entry;
    }

    public function adjustRawStockTarget(
        int $houseId,
        int $productId,
        int $variantId,
        int $colourId,
        int $targetQty,
        float $targetWeight,
        string $reason,
        User $actor,
        string $floor = DepartmentCode::BottomFloor->value,
    ): StockLedgerEntry {
        $trimmedReason = $this->requireManualReason($reason);
        $roundedTargetWeight = round($targetWeight, 3);

        if ($targetQty < 0 || $roundedTargetWeight < 0) {
            throw new InvalidArgumentException(AppMessage::get('stock.negative_target'));
        }

        $entry = DB::transaction(function () use (
            $houseId,
            $productId,
            $variantId,
            $colourId,
            $targetQty,
            $roundedTargetWeight,
            $trimmedReason,
            $actor,
            $floor
        ): StockLedgerEntry {
            House::query()->whereKey($houseId)->lockForUpdate()->firstOrFail();

            ['qty' => $currentQty, 'weight' => $currentWeight] = $this->comboBalance($houseId, $productId, $variantId, $colourId);
            $qtyDelta = $targetQty - $currentQty;
            $weightDelta = round($roundedTargetWeight - $currentWeight, 3);

            if ($qtyDelta === 0 && abs($weightDelta) < 0.001) {
                throw new InvalidArgumentException(AppMessage::get('stock.no_change'));
            }

            $code = 'ADJ-'.str_pad((string) ((StockLedgerEntry::query()->max('id') ?? 0) + 1), 4, '0', STR_PAD_LEFT);
            $entry = $this->createLockedEntry(
                houseId: $houseId,
                productId: $productId,
                variantId: $variantId,
                colourId: $colourId,
                type: LedgerEntryType::Correction,
                qtyDelta: $qtyDelta,
                weightDelta: $weightDelta,
                referenceType: 'manual_adjustment',
                referenceId: 0,
                referenceCode: $code,
                actor: $actor,
                reason: $trimmedReason,
                floor: $floor,
            );

            $this->audit->log(
                actor: $actor,
                action: 'manual_raw_stock_edit',
                recordType: 'stock_ledger',
                recordId: $entry->id,
                recordLabel: $code,
                summary: sprintf('%s edited raw stock balance (%d -> %d qty, %.3f -> %.3f kg)', $actor->name, $currentQty, $targetQty, $currentWeight, $roundedTargetWeight),
                beforeValues: [
                    'qty' => $currentQty,
                    'weight' => number_format($currentWeight, 3, '.', '').' kg',
                ],
                afterValues: [
                    'qty' => $targetQty,
                    'weight' => number_format($roundedTargetWeight, 3, '.', '').' kg',
                    'reason' => $trimmedReason,
                ],
                houseId: $houseId,
            );

            return $entry;
        });

        $this->cache->invalidateMany(['stock', 'dashboard']);

        return $entry;
    }

    public function clearRawStockBalance(
        int $houseId,
        int $productId,
        int $variantId,
        int $colourId,
        string $reason,
        User $actor,
        string $floor = DepartmentCode::BottomFloor->value,
    ): StockLedgerEntry {
        $trimmedReason = $this->requireManualReason($reason);

        $entry = DB::transaction(function () use (
            $houseId,
            $productId,
            $variantId,
            $colourId,
            $trimmedReason,
            $actor,
            $floor
        ): StockLedgerEntry {
            House::query()->whereKey($houseId)->lockForUpdate()->firstOrFail();

            ['qty' => $currentQty, 'weight' => $currentWeight] = $this->comboBalance($houseId, $productId, $variantId, $colourId);
            if ($currentQty === 0 && abs($currentWeight) < 0.001) {
                throw new InvalidArgumentException(AppMessage::get('stock.already_zero'));
            }

            $qtyDelta = -$currentQty;
            $weightDelta = round(-$currentWeight, 3);
            $code = 'CLR-'.str_pad((string) ((StockLedgerEntry::query()->max('id') ?? 0) + 1), 4, '0', STR_PAD_LEFT);

            $entry = $this->createLockedEntry(
                houseId: $houseId,
                productId: $productId,
                variantId: $variantId,
                colourId: $colourId,
                type: LedgerEntryType::Correction,
                qtyDelta: $qtyDelta,
                weightDelta: $weightDelta,
                referenceType: 'manual_clear',
                referenceId: 0,
                referenceCode: $code,
                actor: $actor,
                reason: $trimmedReason,
                floor: $floor,
            );

            $this->audit->log(
                actor: $actor,
                action: 'manual_raw_stock_clear',
                recordType: 'stock_ledger',
                recordId: $entry->id,
                recordLabel: $code,
                summary: sprintf('%s cleared raw stock (%d qty, %.3f kg)', $actor->name, $currentQty, $currentWeight),
                beforeValues: [
                    'qty' => $currentQty,
                    'weight' => number_format($currentWeight, 3, '.', '').' kg',
                ],
                afterValues: [
                    'qty' => 0,
                    'weight' => '0.000 kg',
                    'reason' => $trimmedReason,
                ],
                houseId: $houseId,
            );

            return $entry;
        });

        $this->cache->invalidateMany(['stock', 'dashboard']);

        return $entry;
    }

    public function currentRawStockWeight(int $houseId, int $productId, int $variantId, int $colourId): float
    {
        $sum = StockLedgerEntry::query()
            ->where('house_id', $houseId)
            ->where('product_id', $productId)
            ->where('product_variant_id', $variantId)
            ->where('colour_id', $colourId)
            ->sum('weight_delta');

        return round((float) $sum, 3);
    }

    public function houseTotalWeight(int $houseId): float
    {
        $sum = StockLedgerEntry::query()->where('house_id', $houseId)->sum('weight_delta');

        return round((float) $sum, 3);
    }

    public function houseRawStockSummary(?int $houseId = null): Collection
    {
        $cacheKey = 'house_summary_v2:'.($houseId ?? 'all');

        $rows = $this->cache->remember('stock', $cacheKey, 120, function () use ($houseId): array {
            $houses = House::query()
                ->when($houseId, fn ($q) => $q->where('id', $houseId))
                ->orderBy('id')
                ->get();

            $weightsByHouse = StockLedgerEntry::query()
                ->selectRaw('house_id, COALESCE(SUM(weight_delta), 0) as total_weight')
                ->groupBy('house_id')
                ->pluck('total_weight', 'house_id');

            $slipsByHouse = Slip::query()
                ->selectRaw('house_id, COUNT(*) as slip_count')
                ->where('approved_weight', '>', 0)
                ->groupBy('house_id')
                ->pluck('slip_count', 'house_id');

            return $houses->map(fn (House $house) => [
                'id' => $house->id,
                'name' => $house->name,
                'code' => $house->code,
                'area' => $house->area,
                'total_weight' => round((float) ($weightsByHouse[$house->id] ?? 0), 3),
                'slip_count' => (int) ($slipsByHouse[$house->id] ?? 0),
            ])->values()->all();
        });

        return collect($rows);
    }

    public function rawStockBreakdown(array $filters = []): Collection
    {
        $query = StockLedgerEntry::query()
            ->join('houses', 'houses.id', '=', 'stock_ledger_entries.house_id')
            ->join('products', 'products.id', '=', 'stock_ledger_entries.product_id')
            ->join('product_variants', 'product_variants.id', '=', 'stock_ledger_entries.product_variant_id')
            ->join('product_variant_colours', 'product_variant_colours.id', '=', 'stock_ledger_entries.colour_id')
            ->selectRaw('
                stock_ledger_entries.house_id,
                houses.name as house_name,
                stock_ledger_entries.product_id,
                products.name as product_name,
                products.code as product_code,
                products.counting_unit,
                stock_ledger_entries.product_variant_id,
                product_variants.name as variant_name,
                stock_ledger_entries.colour_id,
                product_variant_colours.name as colour_name,
                COALESCE(SUM(stock_ledger_entries.qty_delta), 0) as qty,
                COALESCE(SUM(stock_ledger_entries.weight_delta), 0) as weight
            ')
            ->when($filters['house_id'] ?? null, fn ($q, $v) => $q->where('stock_ledger_entries.house_id', $v))
            ->when($filters['product_id'] ?? null, fn ($q, $v) => $q->where('stock_ledger_entries.product_id', $v))
            ->when($filters['variant_id'] ?? null, fn ($q, $v) => $q->where('stock_ledger_entries.product_variant_id', $v))
            ->when($filters['colour_id'] ?? null, fn ($q, $v) => $q->where('stock_ledger_entries.colour_id', $v))
            ->groupBy([
                'stock_ledger_entries.house_id',
                'houses.name',
                'stock_ledger_entries.product_id',
                'products.name',
                'products.code',
                'products.counting_unit',
                'stock_ledger_entries.product_variant_id',
                'product_variants.name',
                'stock_ledger_entries.colour_id',
                'product_variant_colours.name',
            ])
            ->havingRaw('COALESCE(SUM(stock_ledger_entries.weight_delta), 0) != 0 OR COALESCE(SUM(stock_ledger_entries.qty_delta), 0) != 0')
            ->orderBy('houses.name')
            ->orderBy('products.name');

        return $query->get()->map(fn ($row) => [
            'house_id' => (int) $row->house_id,
            'house_name' => $row->house_name,
            'product_id' => (int) $row->product_id,
            'product_name' => $row->product_name,
            'product_code' => $row->product_code,
            'counting_unit' => $row->counting_unit,
            'product_variant_id' => (int) $row->product_variant_id,
            'variant_name' => $row->variant_name,
            'colour_id' => (int) $row->colour_id,
            'colour_name' => $row->colour_name,
            'qty' => (int) $row->qty,
            'weight' => round((float) $row->weight, 3),
        ]);
    }

    private function requireManualReason(string $reason): string
    {
        $trimmed = trim($reason);
        if ($trimmed === '') {
            throw new InvalidArgumentException(AppMessage::get('stock.reason_required'));
        }

        return $trimmed;
    }

    /**
     * @return array{qty: int, weight: float}
     */
    private function comboBalance(int $houseId, int $productId, int $variantId, int $colourId): array
    {
        $totals = StockLedgerEntry::query()
            ->selectRaw('COALESCE(SUM(qty_delta), 0) as qty, COALESCE(SUM(weight_delta), 0) as weight')
            ->where('house_id', $houseId)
            ->where('product_id', $productId)
            ->where('product_variant_id', $variantId)
            ->where('colour_id', $colourId)
            ->first();

        return [
            'qty' => (int) ($totals?->qty ?? 0),
            'weight' => round((float) ($totals?->weight ?? 0), 3),
        ];
    }

    private function createLockedEntry(
        int $houseId,
        int $productId,
        int $variantId,
        int $colourId,
        LedgerEntryType $type,
        int $qtyDelta,
        float $weightDelta,
        string $referenceType,
        int $referenceId,
        string $referenceCode,
        User $actor,
        ?string $reason,
        string $floor,
    ): StockLedgerEntry {
        $currentHouseTotal = (float) StockLedgerEntry::query()
            ->where('house_id', $houseId)
            ->sum('weight_delta');

        $roundedDelta = round($weightDelta, 3);
        $runningBalance = round($currentHouseTotal + $roundedDelta, 3);

        return StockLedgerEntry::query()->create([
            'house_id' => $houseId,
            'floor' => $floor,
            'product_id' => $productId,
            'product_variant_id' => $variantId,
            'colour_id' => $colourId,
            'entry_type' => $type,
            'qty_delta' => $qtyDelta,
            'weight_delta' => $roundedDelta,
            'running_balance_weight' => $runningBalance,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'reference_code' => $referenceCode,
            'reason' => $reason,
            'actor_id' => $actor->id,
            'occurred_at' => now(),
        ]);
    }
}
