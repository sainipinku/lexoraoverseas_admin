<?php

namespace Tests\Unit;

use App\Models\Department;
use App\Models\House;
use App\Models\Product;
use App\Models\ProductVariantColour;
use App\Models\StockLedgerEntry;
use App\Models\User;
use App\Services\Inventory\StockLedgerService;
use App\Services\Masters\ProductExcelImportService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ProductExcelImportOpeningStockTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
    }

    private function makeExcel(array $rows): UploadedFile
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        foreach ($rows as $rIdx => $row) {
            foreach ($row as $cIdx => $val) {
                $sheet->setCellValue([$cIdx + 1, $rIdx + 1], $val);
            }
        }
        $path = storage_path('framework/testing/import_ext_'.uniqid().'.xlsx');
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        (new Xlsx($spreadsheet))->save($path);

        return new UploadedFile($path, 'products_opening.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    public function test_imports_costing_rates_stage_identifiers_and_opening_stock_idempotently_with_validation(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $house = House::factory()->create(['name' => 'Main House', 'code' => 'MH', 'is_active' => true]);
        $dept = Department::factory()->create(['name' => 'Bottom Floor', 'code' => 'bottom_floor', 'is_active' => true]);

        $file = $this->makeExcel([
            ['Code', 'Name', 'Stage', 'Identifier', 'Variant', 'Colour', 'SKU', 'Unit', 'Cost Rate', 'Opening Qty', 'Opening Weight', 'House', 'Department', 'Location'],
            ['P-201', 'Kraft Paper', 'raw_material', 'ID-KRAFT-201', '120 GSM', 'Brown', 'SKU-KP-BRN', 'kg', '48.50', '15', '300.500', 'Main House', 'Bottom Floor', 'Rack A1'],
            ['P-202', 'Cut Sheet', 'semi_finished', 'ID-CUT-202', '2 mm', 'White', 'SKU-CS-WHT', 'pcs', '112.00', '0', '0', '', '', ''],
            // Duplicate SKU & missing/invalid opening stock cases
            ['P-203', 'Bad Cost', 'raw_material', 'ID-BAD-203', '1 mm', 'Red', 'SKU-KP-BRN', 'kg', '-10', '5', '10', 'Main House', 'Bottom Floor', ''],
            ['P-204', 'Missing House', 'finished', 'ID-FIN-204', 'Std', 'Blue', 'SKU-FIN-BLU', 'pcs', '250', '10', '50', 'Unknown House', '', ''],
        ]);

        /** @var ProductExcelImportService $service */
        $service = app(ProductExcelImportService::class);
        $batch = $service->upload($file, $admin);
        $previewed = $service->preview($batch, [
            'code' => 'Code',
            'name' => 'Name',
            'product_stage' => 'Stage',
            'agreed_identifier' => 'Identifier',
            'variant' => 'Variant',
            'colour' => 'Colour',
            'sku_code' => 'SKU',
            'unit' => 'Unit',
            'cost_rate' => 'Cost Rate',
            'opening_qty' => 'Opening Qty',
            'opening_weight' => 'Opening Weight',
            'opening_house' => 'House',
            'opening_department' => 'Department',
            'opening_location' => 'Location',
        ]);

        $this->assertSame(2, $previewed->new_count);
        $this->assertSame(2, $previewed->problem_count);

        $confirmed = $service->confirm($previewed, $admin);
        $this->assertSame('completed', $confirmed->status);

        $product = Product::query()->where('code', 'P-201')->firstOrFail();
        $this->assertSame('raw_material', $product->product_stage->value);
        $this->assertSame('ID-KRAFT-201', $product->agreed_identifier);
        $this->assertSame('48.50', (string) $product->cost_rate);

        $colour = ProductVariantColour::query()->where('sku_code', 'SKU-KP-BRN')->firstOrFail();
        $this->assertSame('48.50', (string) $colour->cost_rate);

        $this->assertSame(300.500, app(StockLedgerService::class)->currentRawStockWeight($house->id, $product->id, $colour->product_variant_id, $colour->id));
        $ledgerRow = StockLedgerEntry::query()->where('reference_type', 'excel_opening')->firstOrFail();
        $this->assertSame($dept->id, $ledgerRow->department_id);
        $this->assertSame('Rack A1', $ledgerRow->location_name);
        $this->assertSame('48.50', (string) $ledgerRow->unit_cost);

        // Confirming again is idempotent (no duplicate opening stock)
        $service->confirm($confirmed->fresh(), $admin);
        $this->assertSame(1, StockLedgerEntry::query()->where('reference_type', 'excel_opening')->count());
    }
}
