<?php

namespace Tests\Feature;

use App\Enums\PartyType;
use App\Models\Department;
use App\Models\House;
use App\Models\ImportBatch;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\StockDeskDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class WebExcelImportAndCrudTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(StockDeskDemoSeeder::class);
    }

    public function test_excel_import_four_step_http_workflow_and_error_sheet_download(): void
    {
        $admin = User::query()->where('login_id', 'anil.rao')->firstOrFail();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $rows = [
            ['Product Code', 'Product Name', 'Variant', 'Colour', 'Unit'],
            ['P-101', 'Poly Sheet', '2 mm', 'White', 'kg'],
            ['P-201', 'HDPE Liner', '1.5 mm', 'Black', 'kg'],
            ['P-202', 'Bad Row', '2 mm', '', 'kg'],
        ];
        foreach ($rows as $rIdx => $row) {
            foreach ($row as $cIdx => $val) {
                $sheet->setCellValue([$cIdx + 1, $rIdx + 1], $val);
            }
        }
        $path = storage_path('framework/testing/http_import_'.uniqid().'.xlsx');
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        (new Xlsx($spreadsheet))->save($path);
        $upload = new UploadedFile($path, 'catalog.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $this->actingAs($admin)
            ->post('/masters/products/import/upload', ['file' => $upload])
            ->assertRedirect();

        $batch = ImportBatch::query()->latest('id')->firstOrFail();

        $this->actingAs($admin)
            ->post("/masters/products/import/{$batch->id}/preview", [
                'mapping' => [
                    'code' => 'Product Code',
                    'name' => 'Product Name',
                    'variant' => 'Variant',
                    'colour' => 'Colour',
                    'unit' => 'Unit',
                ],
            ])
            ->assertRedirect();

        $batch->refresh();
        $this->assertSame(1, $batch->new_count);
        $this->assertSame(1, $batch->update_count);
        $this->assertSame(1, $batch->problem_count);

        $this->actingAs($admin)
            ->post("/masters/products/import/{$batch->id}/confirm")
            ->assertRedirect();

        $this->assertSame(1, Product::query()->where('code', 'P-101')->count());
        $this->assertDatabaseHas('products', ['code' => 'P-201', 'name' => 'HDPE Liner']);

        $download = $this->actingAs($admin)
            ->get("/masters/products/import/{$batch->id}/errors")
            ->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $download->headers->get('Content-Type'));
    }

    public function test_excel_import_returns_json_payloads_for_modal_wizard_requests(): void
    {
        $admin = User::query()->where('login_id', 'anil.rao')->firstOrFail();

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            ['Product Code', 'Product Name', 'Variant', 'Colour', 'Unit'],
            ['P-250', 'Modal Film', '3 mm', 'Clear', 'kg'],
        ]);
        $path = storage_path('framework/testing/modal_import_'.uniqid().'.xlsx');
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        (new Xlsx($spreadsheet))->save($path);
        $upload = new UploadedFile($path, 'modal.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $uploadRes = $this->actingAs($admin)
            ->postJson('/masters/products/import/upload', ['file' => $upload])
            ->assertOk()
            ->assertJsonPath('batch.status', 'uploaded');

        $batchId = $uploadRes->json('batch.id');

        $this->actingAs($admin)
            ->postJson("/masters/products/import/{$batchId}/preview", [
                'mapping' => [
                    'code' => 'Product Code',
                    'name' => 'Product Name',
                    'variant' => 'Variant',
                    'colour' => 'Colour',
                    'unit' => 'Unit',
                ],
            ])
            ->assertOk()
            ->assertJsonPath('batch.status', 'previewed')
            ->assertJsonPath('batch.new_count', 1);

        $this->actingAs($admin)
            ->postJson("/masters/products/import/{$batchId}/confirm")
            ->assertOk()
            ->assertJsonPath('batch.status', 'completed');

        $this->assertDatabaseHas('products', ['code' => 'P-250', 'name' => 'Modal Film']);
    }

    public function test_parties_delivery_persons_and_tl_links_crud_and_post_seed_slip_numbering(): void
    {
        $superAdmin = User::query()->where('login_id', 'neha.joshi')->firstOrFail();
        $tl = User::query()->where('login_id', 'ramesh.m')->firstOrFail();
        $house3 = House::query()->where('code', 'H3')->firstOrFail();
        $bottomDept = Department::query()->where('code', 'bottom_floor')->firstOrFail();

        $this->actingAs($superAdmin)->post('/masters/parties', [
            'type' => PartyType::Supplier->value,
            'name' => 'Jaipur Polymers',
            'contact_person' => 'Suresh',
            'phone' => '9898989898',
            'city' => 'Jaipur',
        ])->assertRedirect();

        $party = Party::query()->where('name', 'Jaipur Polymers')->firstOrFail();
        $this->actingAs($superAdmin)->put("/masters/parties/{$party->id}", [
            'name' => 'Jaipur Polymers Ltd',
            'city' => 'Kota',
        ])->assertRedirect();
        $this->assertDatabaseHas('parties', ['id' => $party->id, 'city' => 'Kota']);

        $this->actingAs($superAdmin)->post('/masters/delivery-persons', [
            'name' => 'Karan Singh',
            'phone' => '9777777777',
            'vehicle_number' => 'RJ14 ZZ 9999',
            'house_ids' => [$house3->id],
        ])->assertRedirect();
        $this->assertDatabaseHas('delivery_persons', ['name' => 'Karan Singh']);

        $this->actingAs($superAdmin)->put("/people/tl-links/{$tl->id}", [
            'department_id' => $bottomDept->id,
            'house_ids' => [$house3->id],
        ])->assertRedirect();
        $this->assertTrue($tl->fresh()->houses()->where('houses.id', $house3->id)->exists());

        // Post-seed TL receipt creation should auto-advance slip/receipt numbers without colliding with 1051/R-0233
        $product = Product::query()->where('code', 'P-101')->with('variants.colours')->firstOrFail();
        $variant = $product->variants->first();
        $colour = $variant->colours->first();

        $this->actingAs($tl, 'sanctum')
            ->postJson('/api/v1/tl/receipts', [
                'house_id' => $house3->id,
                'supplier_id' => $party->id,
                'slips' => [[
                    'product_id' => $product->id,
                    'product_variant_id' => $variant->id,
                    'colour_id' => $colour->id,
                    'qty' => 5,
                    'gross_weight' => 52.000,
                    'tare_weight' => 2.000,
                ]],
            ])
            ->assertCreated();
    }

    public function test_parties_and_delivery_persons_deactivate_delete_and_restore_lifecycle(): void
    {
        $superAdmin = User::query()->where('login_id', 'neha.joshi')->firstOrFail();

        $party = Party::query()->create([
            'type' => PartyType::Client->value,
            'name' => 'Test Client Alpha',
            'is_active' => true,
        ]);

        $person = \App\Models\DeliveryPerson::query()->create([
            'name' => 'Vikram Carrier',
            'phone' => '9812312312',
            'is_active' => true,
        ]);

        // Deactivate -> Activate -> Soft Delete -> Restore for Party
        $this->actingAs($superAdmin)->patch("/masters/parties/{$party->id}/status", ['is_active' => false])->assertRedirect();
        $this->assertFalse($party->fresh()->is_active);
        $this->actingAs($superAdmin)->patch("/masters/parties/{$party->id}/status", ['is_active' => true])->assertRedirect();
        $this->assertTrue($party->fresh()->is_active);

        $this->actingAs($superAdmin)->delete("/masters/parties/{$party->id}")->assertRedirect();
        $this->assertSoftDeleted('parties', ['id' => $party->id]);

        $this->actingAs($superAdmin)->get('/masters/parties?tab=client&status=deleted')
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $p) => $p->component('Masters/ClientsSuppliers')->has('parties.data', 1));

        $this->actingAs($superAdmin)->post("/masters/parties/{$party->id}/restore")->assertRedirect();
        $this->assertNull($party->fresh()->deleted_at);

        // Deactivate -> Activate -> Soft Delete -> Restore for Delivery Person
        $this->actingAs($superAdmin)->patch("/masters/delivery-persons/{$person->id}/status", ['is_active' => false])->assertRedirect();
        $this->assertFalse($person->fresh()->is_active);
        $this->actingAs($superAdmin)->patch("/masters/delivery-persons/{$person->id}/status", ['is_active' => true])->assertRedirect();
        $this->assertTrue($person->fresh()->is_active);

        $this->actingAs($superAdmin)->delete("/masters/delivery-persons/{$person->id}")->assertRedirect();
        $this->assertSoftDeleted('delivery_persons', ['id' => $person->id]);

        $this->actingAs($superAdmin)->get('/masters/delivery-persons?status=deleted')
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $p) => $p->component('Masters/DeliveryPersons')->has('deliveryPersons.data', 1));

        $this->actingAs($superAdmin)->post("/masters/delivery-persons/{$person->id}/restore")->assertRedirect();
        $this->assertNull($person->fresh()->deleted_at);
    }

    public function test_products_deactivate_delete_and_restore_lifecycle(): void
    {
        $superAdmin = User::query()->where('login_id', 'neha.joshi')->firstOrFail();

        $product = Product::query()->create([
            'code' => 'P-901',
            'name' => 'Test Lifecycle Sheet',
            'counting_unit' => 'kg',
            'is_active' => true,
        ]);

        // Deactivate -> Activate -> Soft Delete -> Deleted filter -> Restore
        $this->actingAs($superAdmin)->patch("/masters/products/{$product->id}/status", ['is_active' => false])->assertRedirect();
        $this->assertFalse($product->fresh()->is_active);

        $this->actingAs($superAdmin)->patch("/masters/products/{$product->id}/status", ['is_active' => true])->assertRedirect();
        $this->assertTrue($product->fresh()->is_active);

        $this->actingAs($superAdmin)->delete("/masters/products/{$product->id}")->assertRedirect();
        $this->assertSoftDeleted('products', ['id' => $product->id]);

        // Auto-generated code must skip soft-deleted P-901 (generate P-902)
        $this->actingAs($superAdmin)->post('/masters/products', [
            'name' => 'Next Auto Sheet',
            'counting_unit' => 'kg',
            'is_active' => true,
            'variants' => [],
        ])->assertRedirect();
        $this->assertDatabaseHas('products', ['code' => 'P-902', 'name' => 'Next Auto Sheet']);

        $this->actingAs($superAdmin)->get('/masters/products?status=deleted')
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $p) => $p->component('Masters/Products')->has('products.data', 1));

        $this->actingAs($superAdmin)->post("/masters/products/{$product->id}/restore")->assertRedirect();
        $this->assertNull($product->fresh()->deleted_at);
    }
}
