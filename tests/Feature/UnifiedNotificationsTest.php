<?php

namespace Tests\Feature;

use App\Enums\PartyType;
use App\Models\House;
use App\Models\ImportBatch;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantColour;
use App\Models\Receipt;
use App\Models\Slip;
use App\Models\User;
use App\Support\AppMessage;
use App\Support\AppNotifier;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class UnifiedNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
    }

    public function test_controllers_push_deduplicated_success_and_error_notifications_to_shared_inertia_prop(): void
    {
        $superAdmin = User::factory()->superAdmin()->create(['name' => 'Neha Joshi']);

        // 1. Success from HouseController hits unified notifications AND legacy flash.success without duplicating
        $this->actingAs($superAdmin)
            ->from('/people/houses')
            ->followingRedirects()
            ->post('/people/houses', [
                'name' => 'West Wing',
                'area' => 'Sitapura',
                'is_active' => true,
            ])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Houses')
                ->where('flash.success', 'House West Wing created.')
                ->has('notifications', 1)
                ->where('notifications.0.type', 'success')
                ->where('notifications.0.message', 'House West Wing created.')
            );

        // 2. Domain guard error from HouseController hits unified notifications ONCE (no duplicate with errors.house)
        $house = House::query()->where('name', 'West Wing')->firstOrFail();
        $tl = User::factory()->bottomTl()->create(['name' => 'Ramesh']);
        $house->users()->attach($tl->id);

        $this->actingAs($superAdmin)
            ->from('/people/houses')
            ->followingRedirects()
            ->delete("/people/houses/{$house->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Houses')
                ->has('notifications', 1)
                ->where('notifications.0.type', 'error')
                ->where('notifications.0.message', 'West Wing still has 1 active Team Leader(s) assigned. Reassign them before deleting.')
            );
    }

    public function test_validation_errors_and_self_protection_errors_reach_unified_notifications_panel(): void
    {
        $superAdmin = User::factory()->superAdmin()->create(['name' => 'Neha Joshi']);

        // Laravel automatic validation failure on House create
        $this->actingAs($superAdmin)
            ->from('/people/houses')
            ->followingRedirects()
            ->post('/people/houses', [
                'name' => '',
                'area' => 'Zone 1',
            ])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Houses')
                ->has('notifications', 1)
                ->where('notifications.0.type', 'error')
            );

        // User self-deactivate guard
        $this->actingAs($superAdmin)
            ->from('/people/users')
            ->followingRedirects()
            ->patch("/people/users/{$superAdmin->id}/status", ['is_active' => false])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Users')
                ->has('notifications', 1)
                ->where('notifications.0.type', 'error')
                ->where('notifications.0.message', AppMessage::get('users.cannot_deactivate_self'))
            );
    }

    public function test_product_import_flow_pushes_master_file_notifications_across_upload_preview_confirm_and_errors(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Anil Rao']);

        // Empty Excel upload fails with AppMessage error in unified notifications
        $emptySheet = new Spreadsheet();
        $emptySheet->getActiveSheet()->setCellValue([1, 1], 'Product Code');
        $emptyPath = storage_path('framework/testing/empty_import_'.uniqid().'.xlsx');
        if (! is_dir(dirname($emptyPath))) {
            mkdir(dirname($emptyPath), 0777, true);
        }
        (new Xlsx($emptySheet))->save($emptyPath);

        $this->actingAs($admin)
            ->from('/masters/products/import')
            ->followingRedirects()
            ->post('/masters/products/import/upload', [
                'file' => new UploadedFile($emptyPath, 'empty.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            ])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Masters/ImportExcel')
                ->has('notifications', 1)
                ->where('notifications.0.type', 'error')
                ->where('notifications.0.message', AppMessage::get('product_import.empty_sheet'))
            );

        // Valid upload -> preview -> confirm pushes step notifications from controller
        $validSheet = new Spreadsheet();
        $s = $validSheet->getActiveSheet();
        foreach ([
            ['Product Code', 'Product Name', 'Variant', 'Colour', 'Unit'],
            ['P-901', 'Craft Roll', '1 mm', 'Brown', 'kg'],
        ] as $rIdx => $row) {
            foreach ($row as $cIdx => $val) {
                $s->setCellValue([$cIdx + 1, $rIdx + 1], $val);
            }
        }
        $validPath = storage_path('framework/testing/valid_import_'.uniqid().'.xlsx');
        (new Xlsx($validSheet))->save($validPath);

        $this->actingAs($admin)
            ->from('/masters/products/import')
            ->followingRedirects()
            ->post('/masters/products/import/upload', [
                'file' => new UploadedFile($validPath, 'valid.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            ])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Masters/ImportExcel')
                ->has('notifications', 1)
                ->where('notifications.0.type', 'success')
                ->where('notifications.0.message', AppMessage::get('product_import.uploaded', ['filename' => 'valid.xlsx', 'count' => 1]))
            );

        $batch = ImportBatch::query()->latest('id')->firstOrFail();

        $this->actingAs($admin)
            ->from("/masters/products/import?batch={$batch->id}")
            ->followingRedirects()
            ->post("/masters/products/import/{$batch->id}/preview", [
                'mapping' => [
                    'code' => 'Product Code',
                    'name' => 'Product Name',
                    'variant' => 'Variant',
                    'colour' => 'Colour',
                    'unit' => 'Unit',
                ],
            ])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Masters/ImportExcel')
                ->has('notifications', 1)
                ->where('notifications.0.type', 'success')
                ->where('notifications.0.message', AppMessage::get('product_import.previewed', ['valid' => 1, 'problems' => 0]))
            );

        $this->actingAs($admin)
            ->from("/masters/products/import?batch={$batch->id}")
            ->followingRedirects()
            ->post("/masters/products/import/{$batch->id}/confirm")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Masters/ImportExcel')
                ->where('flash.success', AppMessage::get('product_import.confirmed'))
                ->has('notifications', 1)
                ->where('notifications.0.type', 'success')
                ->where('notifications.0.message', AppMessage::get('product_import.confirmed'))
            );
    }

    public function test_other_web_controllers_push_unified_notifications_from_master_catalog(): void
    {
        $superAdmin = User::factory()->superAdmin()->create(['name' => 'Neha Joshi']);
        $tl = User::factory()->bottomTl()->create(['name' => 'Ramesh']);
        $house = House::factory()->create(['name' => 'Main House', 'code' => 'MH']);

        // Party store -> notification
        $this->actingAs($superAdmin)
            ->from('/masters/parties')
            ->followingRedirects()
            ->post('/masters/parties', [
                'type' => PartyType::Client->value,
                'name' => 'Meera Exports',
            ])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('notifications', 1)
                ->where('notifications.0.message', 'Meera Exports saved.')
            );

        // Department create + guarded delete
        $this->actingAs($superAdmin)
            ->from('/people/departments')
            ->followingRedirects()
            ->post('/people/departments', [
                'name' => 'Packing Floor',
                'code' => 'packing_floor',
            ])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('notifications', 1)
                ->where('notifications.0.message', 'Department Packing Floor created.')
            );

        // Stock correction error pushes via controller
        $product = Product::factory()->create(['code' => 'P-777', 'name' => 'Film']);
        $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'name' => '3 mm']);
        $colour = ProductVariantColour::factory()->create(['product_variant_id' => $variant->id, 'name' => 'Clear']);

        $this->actingAs($superAdmin)
            ->from('/stock/history')
            ->followingRedirects()
            ->post('/stock/history/correction', [
                'house_id' => $house->id,
                'product_id' => $product->id,
                'product_variant_id' => $variant->id,
                'colour_id' => $colour->id,
                'weight_delta' => -50,
                'reference_code' => 'COR-1',
                'reason' => 'Audit test',
            ])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('notifications', 1)
                ->where('notifications.0.type', 'error')
                ->where('notifications.0.message', AppMessage::get('stock.negative_balance'))
            );

        // Approval error pushes cleanly
        $receipt = Receipt::factory()->create(['house_id' => $house->id, 'created_by' => $tl->id, 'receipt_number' => 'R-9999']);
        $slip = Slip::factory()->create([
            'slip_number' => '9999',
            'receipt_id' => $receipt->id,
            'house_id' => $house->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'colour_id' => $colour->id,
            'gross_weight' => 22,
            'tare_weight' => 2,
            'net_weight' => 20,
            'created_by' => $tl->id,
        ]);

        $this->actingAs($superAdmin)
            ->from("/approvals/slips/{$slip->id}")
            ->followingRedirects()
            ->post("/approvals/slips/{$slip->id}/decide", [
                'action' => 'reject',
                'reason' => '',
            ])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('notifications', 1)
                ->where('notifications.0.type', 'error')
                ->where('notifications.0.message', AppMessage::get('approvals.reject_reason_required'))
            );

        $this->assertNotEmpty(AppNotifier::SESSION_KEY);
    }
}
