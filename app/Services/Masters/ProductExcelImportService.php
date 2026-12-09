<?php

namespace App\Services\Masters;

use App\Models\ImportBatch;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantColour;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Cache\StockDeskCacheService;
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

        $existingProducts = Product::query()
            ->with(['variants.colours'])
            ->get()
            ->keyBy(fn (Product $p) => strtoupper($p->code));

        foreach ($rawRows as $entry) {
            $rowNumber = $entry['row_number'];
            $raw = $entry['raw'];

            $code = strtoupper(trim((string) ($raw[$mapping['code'] ?? ''] ?? '')));
            $name = trim((string) ($raw[$mapping['name'] ?? ''] ?? ''));
            $variant = trim((string) ($raw[$mapping['variant'] ?? ''] ?? ''));
            $colour = trim((string) ($raw[$mapping['colour'] ?? ''] ?? ''));
            $unit = trim((string) ($raw[$mapping['unit'] ?? ''] ?? 'kg')) ?: 'kg';

            $message = null;
            if ($code === '') {
                $message = AppMessage::get('product_import.row_missing_code');
            } elseif ($name === '') {
                $message = AppMessage::get('product_import.row_missing_name');
            } elseif ($variant === '') {
                $message = AppMessage::get('product_import.row_missing_variant');
            } elseif ($colour === '') {
                $message = AppMessage::get('product_import.row_missing_colour');
            } else {
                $compositeKey = $code.'|'.strtolower($variant).'|'.strtolower($colour);
                if (isset($seenKeys[$compositeKey])) {
                    $message = AppMessage::get('product_import.row_duplicate');
                }
                $seenKeys[$compositeKey] = true;
            }

            if ($message !== null) {
                $status = 'problem';
                $problemCount++;
                $errorRows[] = [
                    'row' => $rowNumber,
                    'code' => $code,
                    'name' => $name,
                    'variant' => $variant,
                    'colour' => $colour,
                    'unit' => $unit,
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
                'variant' => $variant,
                'colour' => $colour,
                'unit' => $unit,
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

                $product = Product::query()->updateOrCreate(
                    ['code' => $row['code']],
                    [
                        'name' => $row['name'],
                        'counting_unit' => $row['unit'] ?: 'kg',
                        'is_active' => true,
                        'last_imported_at' => $now,
                    ]
                );

                $variant = ProductVariant::query()->firstOrCreate(
                    ['product_id' => $product->id, 'name' => $row['variant']],
                    ['is_active' => true]
                );

                ProductVariantColour::query()->firstOrCreate(
                    ['product_variant_id' => $variant->id, 'name' => $row['colour']],
                    ['is_active' => true]
                );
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

        $this->cache->invalidate('masters');

        return $batch->fresh();
    }

    public function buildErrorSheetBinary(ImportBatch $batch): string
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Import Errors');

        $headers = ['Row', 'Code', 'Name', 'Variant', 'Colour', 'Unit', 'Message'];
        foreach ($headers as $idx => $header) {
            $sheet->setCellValue([$idx + 1, 1], $header);
        }

        $rowIdx = 2;
        foreach ($batch->error_rows_payload ?? [] as $err) {
            $values = [
                $err['row'] ?? '',
                $this->sanitizeFormula($err['code'] ?? ''),
                $this->sanitizeFormula($err['name'] ?? ''),
                $this->sanitizeFormula($err['variant'] ?? ''),
                $this->sanitizeFormula($err['colour'] ?? ''),
                $this->sanitizeFormula($err['unit'] ?? ''),
                $this->sanitizeFormula($err['message'] ?? ''),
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

    private function sanitizeFormula(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }

    private function guessColumnMapping(array $headers): array
    {
        $find = function (array $candidates) use ($headers): string {
            foreach ($headers as $header) {
                $norm = strtolower(str_replace(['_', '-'], ' ', $header));
                foreach ($candidates as $candidate) {
                    if (str_contains($norm, $candidate)) {
                        return $header;
                    }
                }
            }

            return $headers[0] ?? '';
        };

        return [
            'code' => $find(['code', 'sku', 'item id']),
            'name' => $find(['product name', 'name', 'item name']),
            'variant' => $find(['variant', 'size', 'thickness']),
            'colour' => $find(['colour', 'color', 'shade']),
            'unit' => $find(['unit', 'uom']),
        ];
    }
}
