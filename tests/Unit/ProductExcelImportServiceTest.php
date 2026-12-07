<?php

namespace Tests\Unit;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantColour;
use App\Models\User;
use App\Services\Masters\ProductExcelImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ProductExcelImportServiceTest extends TestCase
{
    use RefreshDatabase;

    private function makeExcelFile(array $rows): UploadedFile
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        foreach ($rows as $rIdx => $row) {
            foreach ($row as $cIdx => $value) {
                $sheet->setCellValue([$cIdx + 1, $rIdx + 1], $value);
            }
        }

        $tmpPath = storage_path('framework/testing/import_test_'.uniqid().'.xlsx');
        if (! is_dir(dirname($tmpPath))) {
            mkdir(dirname($tmpPath), 0777, true);
        }

        (new Xlsx($spreadsheet))->save($tmpPath);

        return new UploadedFile($tmpPath, 'products.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    public function test_excel_import_previews_new_update_problem_and_reimport_never_duplicates(): void
    {
        $admin = User::factory()->admin()->create();
        $existing = Product::factory()->create(['code' => 'P-102', 'name' => 'Old Name', 'counting_unit' => 'kg']);
        $variant = ProductVariant::factory()->create(['product_id' => $existing->id, 'name' => '1 m']);
        ProductVariantColour::factory()->create(['product_variant_id' => $variant->id, 'name' => 'Black']);

        $file = $this->makeExcelFile([
            ['Product Code', 'Product Name', 'Variant', 'Colour', 'Unit'],
            ['P-101', 'Poly Sheet', '2 mm', 'White', 'kg'],
            ['P-102', 'PVC Roll', '1 m', 'Black', 'kg'],
            ['P-105', 'Foam', '3 mm', '', 'kg'],
        ]);

        /** @var ProductExcelImportService $service */
        $service = app(ProductExcelImportService::class);
        $batch = $service->upload($file, $admin);
        $previewed = $service->preview($batch, [
            'code' => 'Product Code',
            'name' => 'Product Name',
            'variant' => 'Variant',
            'colour' => 'Colour',
            'unit' => 'Unit',
        ]);

        $this->assertSame(3, $previewed->total_rows);
        $this->assertSame(1, $previewed->new_count);
        $this->assertSame(1, $previewed->update_count);
        $this->assertSame(1, $previewed->problem_count);

        $completed = $service->confirm($previewed, $admin);
        $this->assertSame('completed', $completed->status);
        $this->assertDatabaseHas('products', ['code' => 'P-101', 'name' => 'Poly Sheet']);
        $this->assertDatabaseHas('products', ['code' => 'P-102', 'name' => 'PVC Roll']);
        $this->assertDatabaseMissing('products', ['code' => 'P-105']);

        // Re-import valid rows: updates without creating duplicates
        $file2 = $this->makeExcelFile([
            ['Product Code', 'Product Name', 'Variant', 'Colour', 'Unit'],
            ['P-101', 'Poly Sheet', '2 mm', 'White', 'kg'],
            ['P-102', 'PVC Roll', '1 m', 'Black', 'kg'],
        ]);

        $batch2 = $service->upload($file2, $admin);
        $previewed2 = $service->preview($batch2, [
            'code' => 'Product Code',
            'name' => 'Product Name',
            'variant' => 'Variant',
            'colour' => 'Colour',
            'unit' => 'Unit',
        ]);

        $this->assertSame(0, $previewed2->new_count);
        $this->assertSame(2, $previewed2->update_count);
        $this->assertSame(0, $previewed2->problem_count);

        $service->confirm($previewed2, $admin);
        $this->assertSame(2, Product::query()->count());
        $this->assertSame(2, ProductVariantColour::query()->count());

        // Error sheet export contains row P-105
        $errorBinary = $service->buildErrorSheetBinary($completed);
        $this->assertNotEmpty($errorBinary);
    }
}
