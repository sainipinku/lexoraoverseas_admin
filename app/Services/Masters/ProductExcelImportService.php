<?php

namespace App\Services\Masters;

use App\Enums\DepartmentCode;
use App\Enums\LedgerEntryType;
use App\Enums\ProductStage;
use App\Models\Department;
use App\Models\House;
use App\Models\ImportBatch;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantColour;
use App\Models\StockLedgerEntry;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Cache\StockDeskCacheService;
use App\Services\Inventory\StockLedgerService;
use App\Support\AppMessage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ProductExcelImportService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly StockDeskCacheService $cache,
        private readonly StockLedgerService $ledger,
    ) {}

    public function upload(UploadedFile $file, User $uploader): ImportBatch
    {
        $maxRows = (int) config('stockdesk.excel_max_rows', 5000);
        $maxCols = (int) config('stockdesk.excel_max_columns', 30);

        $reader = IOFactory::createReaderForFile($file->getRealPath());
        $reader->setReadDataOnly(true);
        $reader->setReadFilter(new class($maxRows + 2, $maxCols) implements IReadFilter
        {
            public function __construct(private int $maxRow, private int $maxCol) {}

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return $row <= $this->maxRow && Coordinate::columnIndexFromString($columnAddress) <= $this->maxCol;
            }
        });

        $spreadsheet = $reader->load($file->getRealPath());
        $sheet = $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray(null, true, true, false);

        if (count($rows) < 2) {
            throw new InvalidArgumentException(AppMessage::get('product_import.empty_sheet'));
        }

        $headers = array_values(array_map(fn ($v) => trim((string) $v), $rows[0]));
        $dataRows = [];
        foreach (array_slice($rows, 1) as $index => $row) {
            $assoc = [];
            $hasAny = false;
            foreach ($headers as $colIdx => $headerName) {
                $val = isset($row[$colIdx]) ? trim((string) $row[$colIdx]) : '';
                if ($val !== '') {
                    $hasAny = true;
                }
                if ($headerName !== '') {
                    $assoc[$headerName] = $val;
                }
            }
            if ($hasAny) {
                if (count($dataRows) >= $maxRows) {
                    throw new InvalidArgumentException(AppMessage::get('product_import.max_rows_exceeded', ['max_rows' => $maxRows]));
                }
                $dataRows[] = [
                    'row_number' => $index + 2,
                    'raw' => $assoc,
                ];
            }
        }

        return ImportBatch::query()->create([
            'uploaded_by' => $uploader->id,
            'filename' => $file->getClientOriginalName(),
            'headers' => $headers,
            'column_mapping' => $this->guessColumnMapping($headers),
            'total_rows' => count($dataRows),
            'status' => 'uploaded',
            'raw_rows_payload' => $dataRows,
        ]);
    }

    public function preview(ImportBatch $batch, array $mapping): ImportBatch
    {
        $rawRows = $batch->raw_rows_payload ?? [];
        $previewRows = [];
        $errorRows = [];
        $newCount = 0;
        $updateCount = 0;
        $problemCount = 0;
        $seenKeys = [];
        $seenSkus = [];
        $seenAgreedIdentifiers = [];

        $existingProducts = Product::query()
            ->with(['variants.colours'])
            ->get()
            ->keyBy(fn (Product $p) => strtoupper($p->code));

        $existingSkus = ProductVariantColour::query()
            ->whereNotNull('sku_code')
            ->get(['id', 'sku_code', 'product_variant_id'])
            ->keyBy(fn (ProductVariantColour $c) => strtoupper((string) $c->sku_code));

        $activeHouses = House::query()->where('is_active', true)->get();
        $houseLookup = [];
        foreach ($activeHouses as $h) {
            $houseLookup[strtolower($h->name)] = $h;
            $houseLookup[strtolower($h->code)] = $h;
        }

        $activeDepartments = Department::query()->where('is_active', true)->get();
        $deptLookup = [];
        foreach ($activeDepartments as $d) {
            $deptLookup[strtolower($d->name)] = $d;
            $deptLookup[strtolower($d->code)] = $d;
        }

        $defaultHouseId = ! empty($mapping['default_house_id']) ? (int) $mapping['default_house_id'] : null;

        foreach ($rawRows as $entry) {
            $rowNumber = $entry['row_number'];
            $raw = $entry['raw'];

            $code = strtoupper(trim((string) ($raw[$mapping['code'] ?? ''] ?? '')));
            $name = trim((string) ($raw[$mapping['name'] ?? ''] ?? ''));
            $variant = trim((string) ($raw[$mapping['variant'] ?? ''] ?? ''));
            $colour = trim((string) ($raw[$mapping['colour'] ?? ''] ?? ''));
            $unit = trim((string) ($raw[$mapping['unit'] ?? ''] ?? 'kg')) ?: 'kg';
            $stageRaw = trim((string) ($raw[$mapping['product_stage'] ?? ''] ?? ''));
            $agreedIdentifier = strtoupper(trim((string) ($raw[$mapping['agreed_identifier'] ?? ''] ?? '')));
            $skuCode = strtoupper(trim((string) ($raw[$mapping['sku_code'] ?? ''] ?? '')));
            $costRateRaw = trim((string) ($raw[$mapping['cost_rate'] ?? ''] ?? ''));
            $openingQtyRaw = trim((string) ($raw[$mapping['opening_qty'] ?? ''] ?? ''));
            $openingWeightRaw = trim((string) ($raw[$mapping['opening_weight'] ?? ''] ?? ''));
            $openingHouseRaw = trim((string) ($raw[$mapping['opening_house'] ?? ''] ?? ''));
            $openingDeptRaw = trim((string) ($raw[$mapping['opening_department'] ?? ''] ?? ''));
            $openingLocation = trim((string) ($raw[$mapping['opening_location'] ?? ''] ?? ''));

            $stageValue = $this->normalizeStage($stageRaw);
            $costRate = $costRateRaw === '' ? null : (is_numeric($costRateRaw) ? round((float) $costRateRaw, 2) : -1.0);
            $openingQty = $openingQtyRaw === '' ? 0 : (is_numeric($openingQtyRaw) ? (int) round((float) $openingQtyRaw) : -1);
            $openingWeight = $openingWeightRaw === '' ? 0.0 : (is_numeric($openingWeightRaw) ? round((float) $openingWeightRaw, 3) : -1.0);

            $resolvedHouse = null;
            if ($openingHouseRaw !== '') {
                $resolvedHouse = $houseLookup[strtolower($openingHouseRaw)] ?? null;
            } elseif ($defaultHouseId) {
                $resolvedHouse = $activeHouses->firstWhere('id', $defaultHouseId);
            }

            $resolvedDept = $openingDeptRaw !== '' ? ($deptLookup[strtolower($openingDeptRaw)] ?? null) : null;

            $message = null;
            if ($code === '') {
                $message = AppMessage::get('product_import.row_missing_code');
            } elseif ($name === '') {
                $message = AppMessage::get('product_import.row_missing_name');
            } elseif ($variant === '') {
                $message = AppMessage::get('product_import.row_missing_variant');
            } elseif ($colour === '') {
                $message = AppMessage::get('product_import.row_missing_colour');
            } elseif ($stageRaw !== '' && $stageValue === null) {
                $message = AppMessage::get('product_import.row_invalid_stage');
            } elseif ($costRate !== null && $costRate < 0) {
                $message = AppMessage::get('product_import.row_invalid_cost_rate');
            } elseif ($openingQty < 0 || $openingWeight < 0) {
                $message = AppMessage::get('product_import.row_invalid_opening_stock');
            } elseif (($openingWeight > 0 || $openingQty > 0) && ! $resolvedHouse) {
                $message = AppMessage::get('product_import.row_missing_opening_house');
            } else {
                $compositeKey = $code.'|'.strtolower($variant).'|'.strtolower($colour);
                if (isset($seenKeys[$compositeKey])) {
                    $message = AppMessage::get('product_import.row_duplicate');
                }
                $seenKeys[$compositeKey] = true;

                if ($message === null && $agreedIdentifier !== '') {
                    if (isset($seenAgreedIdentifiers[$agreedIdentifier]) && $seenAgreedIdentifiers[$agreedIdentifier] !== $code) {
                        $message = AppMessage::get('product_import.row_duplicate_identifier');
                    }
                    $seenAgreedIdentifiers[$agreedIdentifier] = $code;
                }

                if ($message === null && $skuCode !== '') {
                    if (isset($seenSkus[$skuCode])) {
                        $message = AppMessage::get('product_import.row_duplicate_identifier');
                    }
                    $seenSkus[$skuCode] = true;
                }
            }

            if ($message !== null) {
                $status = 'problem';
                $problemCount++;
                $errorRows[] = [
                    'row' => $rowNumber,
                    'code' => $code,
                    'name' => $name,
                    'product_stage' => $stageRaw,
                    'agreed_identifier' => $agreedIdentifier,
                    'variant' => $variant,
                    'colour' => $colour,
                    'sku_code' => $skuCode,
                    'unit' => $unit,
                    'cost_rate' => $costRateRaw,
                    'opening_qty' => $openingQtyRaw,
                    'opening_weight' => $openingWeightRaw,
                    'opening_house' => $openingHouseRaw,
                    'message' => $message,
                ];
            } else {
                $isExisting = false;
                if ($existingProduct = $existingProducts->get($code)) {
                    $existingVariant = $existingProduct->variants
                        ->first(fn (ProductVariant $v) => strcasecmp($v->name, $variant) === 0);
                    if ($existingVariant) {
                        $existingColour = $existingVariant->colours
                            ->first(fn (ProductVariantColour $c) => strcasecmp($c->name, $colour) === 0);
                        $isExisting = $existingColour !== null;
                    }
                }
                if (! $isExisting && $skuCode !== '' && $existingSkus->has($skuCode)) {
                    $isExisting = false;
                }

                $status = $isExisting ? 'update' : 'new';
                if ($status === 'update') {
                    $updateCount++;
                } else {
                    $newCount++;
                }
            }

            $previewRows[] = [
                'row' => $rowNumber,
                'code' => $code,
                'name' => $name,
                'product_stage' => $stageValue?->value ?? ProductStage::RawMaterial->value,
                'agreed_identifier' => $agreedIdentifier !== '' ? $agreedIdentifier : null,
                'variant' => $variant,
                'colour' => $colour,
                'sku_code' => $skuCode !== '' ? $skuCode : null,
                'unit' => $unit,
                'cost_rate' => $costRate,
                'opening_qty' => $openingQty,
                'opening_weight' => $openingWeight,
                'opening_house_id' => $resolvedHouse?->id,
                'opening_house_name' => $resolvedHouse?->name,
                'opening_department_id' => $resolvedDept?->id,
                'opening_department_code' => $resolvedDept?->code,
                'opening_location' => $openingLocation !== '' ? $openingLocation : null,
                'status' => $status,
                'message' => $message,
            ];
        }

        $batch->forceFill([
            'column_mapping' => $mapping,
            'total_rows' => count($rawRows),
            'new_count' => $newCount,
            'update_count' => $updateCount,
            'problem_count' => $problemCount,
            'status' => 'previewed',
            'preview_payload' => $previewRows,
            'error_rows_payload' => $errorRows,
        ])->save();

        return $batch->fresh();
    }

    public function confirm(ImportBatch $batch, User $actor): ImportBatch
    {
        if ($batch->status === 'completed') {
            return $batch;
        }

        $rows = $batch->preview_payload ?? [];
        $now = now();

        DB::transaction(function () use ($rows, $batch, $actor, $now): void {
            foreach ($rows as $row) {
                if (($row['status'] ?? '') === 'problem') {
                    continue;
                }

                $stage = ProductStage::tryFrom((string) ($row['product_stage'] ?? '')) ?? ProductStage::RawMaterial;
                $costRate = isset($row['cost_rate']) && $row['cost_rate'] !== null ? round((float) $row['cost_rate'], 2) : null;

                $productAttributes = [
                    'name' => $row['name'],
                    'product_stage' => $stage->value,
                    'counting_unit' => $row['unit'] ?: 'kg',
                    'is_active' => true,
                    'last_imported_at' => $now,
                ];
                if (! empty($row['agreed_identifier'])) {
                    $productAttributes['agreed_identifier'] = $row['agreed_identifier'];
                }
                if ($costRate !== null) {
                    $productAttributes['cost_rate'] = $costRate;
                }

                $product = Product::query()->updateOrCreate(
                    ['code' => $row['code']],
                    $productAttributes
                );

                $variant = ProductVariant::query()->firstOrCreate(
                    ['product_id' => $product->id, 'name' => $row['variant']],
                    ['is_active' => true]
                );

                $colour = ProductVariantColour::query()->updateOrCreate(
                    ['product_variant_id' => $variant->id, 'name' => $row['colour']],
                    array_filter([
                        'is_active' => true,
                        'sku_code' => $row['sku_code'] ?? null,
                        'cost_rate' => $costRate,
                    ], fn ($v) => $v !== null)
                );

                $openingWeight = round((float) ($row['opening_weight'] ?? 0), 3);
                $openingQty = (int) ($row['opening_qty'] ?? 0);
                $openingHouseId = isset($row['opening_house_id']) ? (int) $row['opening_house_id'] : null;

                if ($openingHouseId && ($openingWeight > 0 || $openingQty > 0)) {
                    $alreadyPosted = StockLedgerEntry::query()
                        ->where('reference_type', 'excel_opening')
                        ->where('reference_id', $batch->id)
                        ->where('house_id', $openingHouseId)
                        ->where('product_id', $product->id)
                        ->where('product_variant_id', $variant->id)
                        ->where('colour_id', $colour->id)
                        ->exists();

                    if (! $alreadyPosted) {
                        $this->ledger->append(
                            houseId: $openingHouseId,
                            productId: $product->id,
                            variantId: $variant->id,
                            colourId: $colour->id,
                            type: LedgerEntryType::In,
                            qtyDelta: $openingQty,
                            weightDelta: $openingWeight,
                            referenceType: 'excel_opening',
                            referenceId: $batch->id,
                            referenceCode: 'IMP-'.$batch->id,
                            actor: $actor,
                            reason: 'Opening stock imported from '.$batch->filename,
                            floor: (string) ($row['opening_department_code'] ?? DepartmentCode::BottomFloor->value),
                            departmentId: isset($row['opening_department_id']) ? (int) $row['opening_department_id'] : null,
                            locationName: $row['opening_location'] ?? null,
                            stockBucket: $stage->defaultBucket()->value,
                            unitCost: $costRate,
                        );
                    }
                }
            }

            $batch->forceFill([
                'status' => 'completed',
                'completed_at' => $now,
            ])->save();

            $this->audit->log(
                actor: $actor,
                action: 'imported_products',
                recordType: 'import_batch',
                recordId: $batch->id,
                recordLabel: $batch->filename,
                summary: sprintf(
                    '%s imported %s (%d new, %d updated, %d skipped)',
                    $actor->name,
                    $batch->filename,
                    $batch->new_count,
                    $batch->update_count,
                    $batch->problem_count
                ),
                beforeValues: null,
                afterValues: [
                    'new' => $batch->new_count,
                    'updated' => $batch->update_count,
                    'problems' => $batch->problem_count,
                ],
            );
        });

        $this->cache->invalidateMany(['masters', 'stock', 'dashboard']);

        return $batch->fresh();
    }

    public function buildErrorSheetBinary(ImportBatch $batch): string
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Import Errors');

        $headers = ['Row', 'Code', 'Name', 'Stage', 'Identifier', 'Variant', 'Colour', 'SKU', 'Unit', 'Cost Rate', 'Opening Qty', 'Opening Weight', 'House', 'Message'];
        foreach ($headers as $idx => $header) {
            $sheet->setCellValue([$idx + 1, 1], $header);
        }

        $rowIdx = 2;
        foreach ($batch->error_rows_payload ?? [] as $err) {
            $values = [
                $err['row'] ?? '',
                $this->sanitizeFormula((string) ($err['code'] ?? '')),
                $this->sanitizeFormula((string) ($err['name'] ?? '')),
                $this->sanitizeFormula((string) ($err['product_stage'] ?? '')),
                $this->sanitizeFormula((string) ($err['agreed_identifier'] ?? '')),
                $this->sanitizeFormula((string) ($err['variant'] ?? '')),
                $this->sanitizeFormula((string) ($err['colour'] ?? '')),
                $this->sanitizeFormula((string) ($err['sku_code'] ?? '')),
                $this->sanitizeFormula((string) ($err['unit'] ?? '')),
                $this->sanitizeFormula((string) ($err['cost_rate'] ?? '')),
                $this->sanitizeFormula((string) ($err['opening_qty'] ?? '')),
                $this->sanitizeFormula((string) ($err['opening_weight'] ?? '')),
                $this->sanitizeFormula((string) ($err['opening_house'] ?? '')),
                $this->sanitizeFormula((string) ($err['message'] ?? '')),
            ];
            foreach ($values as $colIdx => $val) {
                $sheet->setCellValue([$colIdx + 1, $rowIdx], $val);
            }
            $rowIdx++;
        }

        ob_start();
        (new Xlsx($spreadsheet))->save('php://output');

        return (string) ob_get_clean();
    }

    private function normalizeStage(string $raw): ?ProductStage
    {
        if ($raw === '') {
            return ProductStage::RawMaterial;
        }

        $norm = strtolower(str_replace(['-', ' '], '_', trim($raw)));

        return match ($norm) {
            'raw', 'raw_material', 'raw_materials' => ProductStage::RawMaterial,
            'semi', 'semi_finished', 'semifinished', 'wip' => ProductStage::SemiFinished,
            'finished', 'finished_product', 'finished_products', 'fg' => ProductStage::Finished,
            default => null,
        };
    }

    private function sanitizeFormula(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }

    private function guessColumnMapping(array $headers): array
    {
        $find = function (array $candidates, bool $required = true) use ($headers): string {
            foreach ($headers as $header) {
                $norm = strtolower(str_replace(['_', '-'], ' ', $header));
                foreach ($candidates as $candidate) {
                    if (str_contains($norm, $candidate)) {
                        return $header;
                    }
                }
            }

            return $required ? ($headers[0] ?? '') : '';
        };

        return [
            'code' => $find(['code', 'item id']),
            'name' => $find(['product name', 'name', 'item name']),
            'product_stage' => $find(['stage', 'category', 'type'], false),
            'agreed_identifier' => $find(['identifier', 'barcode', 'agreed'], false),
            'variant' => $find(['variant', 'size', 'thickness']),
            'colour' => $find(['colour', 'color', 'shade']),
            'sku_code' => $find(['sku'], false),
            'unit' => $find(['unit', 'uom'], false),
            'cost_rate' => $find(['cost', 'rate', 'price'], false),
            'opening_qty' => $find(['opening qty', 'qty'], false),
            'opening_weight' => $find(['opening weight', 'opening stock', 'weight'], false),
            'opening_house' => $find(['house', 'warehouse'], false),
            'opening_department' => $find(['department', 'floor', 'dept'], false),
            'opening_location' => $find(['location', 'bin', 'rack'], false),
        ];
    }
}
