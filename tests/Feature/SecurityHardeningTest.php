<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\House;
use App\Models\ImportBatch;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantColour;
use App\Models\Slip;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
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
        $path = storage_path('framework/testing/sec_'.uniqid().'.xlsx');
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        (new Xlsx($spreadsheet))->save($path);

        return new UploadedFile($path, 'sec.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    public function test_admin_cannot_access_another_admins_import_batch(): void
    {
        $adminA = User::factory()->admin()->create();
        $adminB = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();

        $batch = ImportBatch::query()->create([
            'uploaded_by' => $adminA->id,
            'filename' => 'secret.xlsx',
            'headers' => ['Code', 'Name', 'Variant', 'Colour'],
            'column_mapping' => ['code' => 'Code', 'name' => 'Name', 'variant' => 'Variant', 'colour' => 'Colour'],
            'total_rows' => 1,
            'status' => 'previewed',
            'preview_payload' => [],
            'error_rows_payload' => [],
        ]);

        $this->actingAs($adminB)->get("/masters/products/import?batch={$batch->id}")->assertForbidden();
        $this->actingAs($adminB)->post("/masters/products/import/{$batch->id}/preview", [
            'mapping' => ['code' => 'Code', 'name' => 'Name', 'variant' => 'Variant', 'colour' => 'Colour'],
        ])->assertForbidden();
        $this->actingAs($adminB)->post("/masters/products/import/{$batch->id}/confirm")->assertForbidden();
        $this->actingAs($adminB)->get("/masters/products/import/{$batch->id}/errors")->assertForbidden();

        // SuperAdmin can inspect any batch
        $this->actingAs($superAdmin)->get("/masters/products/import?batch={$batch->id}")->assertOk();
    }

    public function test_mismatched_product_variant_colour_hierarchy_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();
        $tl = User::factory()->bottomTl()->create();
        $house = House::factory()->create();
        $tl->houses()->attach($house);

        $prodA = Product::factory()->create(['code' => 'P-101']);
        $varA = ProductVariant::factory()->create(['product_id' => $prodA->id, 'name' => '2 mm']);
        $colA = ProductVariantColour::factory()->create(['product_variant_id' => $varA->id, 'name' => 'White']);

        $prodB = Product::factory()->create(['code' => 'P-102']);
        $varB = ProductVariant::factory()->create(['product_id' => $prodB->id, 'name' => '1 m']);
        $colB = ProductVariantColour::factory()->create(['product_variant_id' => $varB->id, 'name' => 'Black']);

        $this->actingAs($tl, 'sanctum')
            ->postJson('/api/v1/tl/receipts', [
                'house_id' => $house->id,
                'slips' => [[
                    'product_id' => $prodA->id,
                    'product_variant_id' => $varB->id,
                    'colour_id' => $colB->id,
                    'gross_weight' => 50,
                    'tare_weight' => 2,
                ]],
            ])
            ->assertUnprocessable();

        $this->actingAs($admin)
            ->post('/stock/history/correction', [
                'house_id' => $house->id,
                'product_id' => $prodA->id,
                'product_variant_id' => $varA->id,
                'colour_id' => $colB->id,
                'weight_delta' => 10,
                'reference_code' => 'Slip #999',
                'reason' => 'Test mismatch',
            ])
            ->assertSessionHasErrors('colour_id');

        // Valid matching hierarchy succeeds
        Auth::forgetGuards();
        $this->actingAs($tl, 'sanctum')
            ->postJson('/api/v1/tl/receipts', [
                'house_id' => $house->id,
                'slips' => [[
                    'product_id' => $prodA->id,
                    'product_variant_id' => $varA->id,
                    'colour_id' => $colA->id,
                    'gross_weight' => 50,
                    'tare_weight' => 2,
                ]],
            ])
            ->assertCreated();
    }

    public function test_idempotency_key_is_scoped_per_actor_and_does_not_leak_across_tls(): void
    {
        $houseA = House::factory()->create();
        $houseB = House::factory()->create();
        $tlA = User::factory()->bottomTl()->create();
        $tlB = User::factory()->bottomTl()->create();
        $tlA->houses()->attach($houseA);
        $tlB->houses()->attach($houseB);

        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
        $colour = ProductVariantColour::factory()->create(['product_variant_id' => $variant->id]);

        $resA = $this->actingAs($tlA, 'sanctum')->postJson('/api/v1/tl/receipts', [
            'house_id' => $houseA->id,
            'idempotency_key' => 'shared-key-1',
            'slips' => [[
                'product_id' => $product->id,
                'product_variant_id' => $variant->id,
                'colour_id' => $colour->id,
                'gross_weight' => 25,
                'tare_weight' => 1,
            ]],
        ])->assertCreated();

        Auth::forgetGuards();
        $resB = $this->actingAs($tlB, 'sanctum')->postJson('/api/v1/tl/receipts', [
            'house_id' => $houseB->id,
            'idempotency_key' => 'shared-key-1',
            'slips' => [[
                'product_id' => $product->id,
                'product_variant_id' => $variant->id,
                'colour_id' => $colour->id,
                'gross_weight' => 30,
                'tare_weight' => 1,
            ]],
        ])->assertCreated();

        $this->assertNotSame($resA->json('receipt.id'), $resB->json('receipt.id'));
        $this->assertSame($houseB->id, $resB->json('receipt.house_id'));
    }

    public function test_tl_links_rejects_non_tl_user_and_password_reset_or_deactivation_revokes_tokens_and_sessions(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $tl = User::factory()->bottomTl()->create();
        $dept = Department::factory()->create(['code' => 'bottom_floor']);
        $house = House::factory()->create();

        $this->actingAs($superAdmin)
            ->put("/people/tl-links/{$admin->id}", [
                'department_id' => $dept->id,
                'house_ids' => [$house->id],
            ])
            ->assertSessionHasErrors('user');

        $tl->createToken('tl-mobile');
        $this->assertSame(1, $tl->tokens()->count());

        $this->actingAs($superAdmin)
            ->post("/people/users/{$tl->id}/reset-password", [
                'password' => 'StrongPass99',
            ])
            ->assertRedirect();

        $this->assertSame(0, $tl->fresh()->tokens()->count());

        // Deactivation revokes tokens and deletes stored sessions
        $admin->createToken('extra');
        DB::table('sessions')->insert([
            'id' => 'sess-admin-1',
            'user_id' => $admin->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'phpunit',
            'payload' => base64_encode('test'),
            'last_activity' => time(),
        ]);

        $this->actingAs($superAdmin)
            ->put("/people/users/{$admin->id}", [
                'name' => $admin->name,
                'login_id' => $admin->login_id,
                'role' => $admin->role->value,
                'is_active' => false,
            ])
            ->assertRedirect();

        $this->assertSame(0, $admin->fresh()->tokens()->count());
        $this->assertDatabaseMissing('sessions', ['user_id' => $admin->id]);
    }

    public function test_excel_import_enforces_max_rows_limit_and_search_escapes_like_wildcards(): void
    {
        $admin = User::factory()->admin()->create();
        config(['stockdesk.excel_max_rows' => 2]);

        $file = $this->makeExcel([
            ['Product Code', 'Product Name', 'Variant', 'Colour', 'Unit'],
            ['P-1', 'A', '1', 'Red', 'kg'],
            ['P-2', 'B', '1', 'Blue', 'kg'],
            ['P-3', 'C', '1', 'Green', 'kg'],
        ]);

        $this->actingAs($admin)
            ->post('/masters/products/import/upload', ['file' => $file])
            ->assertSessionHasErrors('file');

        $house = House::factory()->create();
        Slip::factory()->create(['slip_number' => '1043', 'house_id' => $house->id]);

        $this->actingAs($admin)
            ->get('/approvals?search=%25')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('slips.data', 0));
    }
}
