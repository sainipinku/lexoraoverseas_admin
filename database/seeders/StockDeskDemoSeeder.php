<?php

namespace Database\Seeders;

use App\Enums\DepartmentCode;
use App\Enums\LedgerEntryType;
use App\Enums\PartyType;
use App\Enums\Platform;
use App\Enums\SlipStatus;
use App\Enums\TransferStatus;
use App\Enums\TransferType;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\DeliveryPerson;
use App\Models\Department;
use App\Models\House;
use App\Models\MixBatch;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantColour;
use App\Models\Receipt;
use App\Models\Slip;
use App\Models\StockLedgerEntry;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class StockDeskDemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(PermissionSeeder::class);

        $bottomDept = Department::query()->firstOrCreate(
            ['code' => DepartmentCode::BottomFloor->value],
            ['name' => 'Bottom Floor', 'description' => 'Receiving, weighing, raw stock and mixing', 'is_active' => true]
        );
        $topDept = Department::query()->firstOrCreate(
            ['code' => DepartmentCode::TopFloor->value],
            ['name' => 'Top Floor', 'description' => 'Painting and printing department', 'is_active' => true]
        );
        Department::query()->firstOrCreate(
            ['code' => DepartmentCode::MidFloor->value],
            ['name' => 'Mid Floor', 'description' => 'Packaging and dispatch coordination', 'is_active' => true]
        );

        $mainHouse = House::query()->firstOrCreate(
            ['code' => 'MH'],
            ['name' => 'Main House', 'area' => 'Sanganer', 'is_active' => true]
        );
        $house2 = House::query()->firstOrCreate(
            ['code' => 'H2'],
            ['name' => 'House 2', 'area' => 'Mansarovar', 'is_active' => true]
        );
        $house3 = House::query()->firstOrCreate(
            ['code' => 'H3'],
            ['name' => 'House 3', 'area' => 'Jhotwara', 'is_active' => true]
        );

        $neha = User::query()->firstOrCreate(
            ['login_id' => 'neha.joshi'],
            [
                'name' => 'Neha Joshi',
                'email' => 'neha.joshi@stockdesk.local',
                'phone' => '9812345670',
                'password' => Hash::make('password'),
                'role' => UserRole::SuperAdmin,
                'platform' => Platform::Web,
                'is_active' => true,
            ]
        );
        $neha->houses()->sync([$mainHouse->id, $house2->id, $house3->id]);

        $anil = User::query()->firstOrCreate(
            ['login_id' => 'anil.rao'],
            [
                'name' => 'Anil Rao',
                'email' => 'anil.rao@stockdesk.local',
                'phone' => '9812345671',
                'password' => Hash::make('password'),
                'role' => UserRole::Admin,
                'platform' => Platform::Web,
                'is_active' => true,
            ]
        );
        $anil->houses()->sync([$mainHouse->id, $house2->id, $house3->id]);

        $ramesh = User::query()->firstOrCreate(
            ['login_id' => 'ramesh.m'],
            [
                'name' => 'Ramesh Meena',
                'email' => 'ramesh.m@stockdesk.local',
                'phone' => '9812345672',
                'password' => Hash::make('password'),
                'role' => UserRole::BottomTl,
                'platform' => Platform::Mobile,
                'department_id' => $bottomDept->id,
                'is_active' => true,
            ]
        );
        $ramesh->houses()->sync([$mainHouse->id, $house2->id]);

        $sunil = User::query()->firstOrCreate(
            ['login_id' => 'sunil.v'],
            [
                'name' => 'Sunil Verma',
                'email' => 'sunil.v@stockdesk.local',
                'phone' => '9812345673',
                'password' => Hash::make('password'),
                'role' => UserRole::BottomTl,
                'platform' => Platform::Mobile,
                'department_id' => $bottomDept->id,
                'is_active' => true,
            ]
        );
        $sunil->houses()->sync([$house2->id, $house3->id]);

        $poly = Product::query()->firstOrCreate(
            ['code' => 'P-101'],
            ['name' => 'Poly Sheet', 'counting_unit' => 'kg', 'is_active' => true, 'last_imported_at' => now()->subDays(1)]
        );
        $poly2mm = ProductVariant::query()->firstOrCreate(['product_id' => $poly->id, 'name' => '2 mm']);
        $poly3mm = ProductVariant::query()->firstOrCreate(['product_id' => $poly->id, 'name' => '3 mm']);
        $poly2mmWhite = ProductVariantColour::query()->firstOrCreate(['product_variant_id' => $poly2mm->id, 'name' => 'White']);
        $poly2mmBlue = ProductVariantColour::query()->firstOrCreate(['product_variant_id' => $poly2mm->id, 'name' => 'Blue']);
        $poly3mmBlue = ProductVariantColour::query()->firstOrCreate(['product_variant_id' => $poly3mm->id, 'name' => 'Blue']);

        $pvc = Product::query()->firstOrCreate(
            ['code' => 'P-102'],
            ['name' => 'PVC Roll', 'counting_unit' => 'kg', 'is_active' => true, 'last_imported_at' => now()->subDays(1)]
        );
        $pvc1m = ProductVariant::query()->firstOrCreate(['product_id' => $pvc->id, 'name' => '1 m']);
        $pvc1mBlack = ProductVariantColour::query()->firstOrCreate(['product_variant_id' => $pvc1m->id, 'name' => 'Black']);

        $foam = Product::query()->firstOrCreate(
            ['code' => 'P-103'],
            ['name' => 'Foam Sheet', 'counting_unit' => 'kg', 'is_active' => false]
        );
        $foam3mm = ProductVariant::query()->firstOrCreate(['product_id' => $foam->id, 'name' => '3 mm']);
        ProductVariantColour::query()->firstOrCreate(['product_variant_id' => $foam3mm->id, 'name' => 'Natural']);

        $omTraders = Party::query()->firstOrCreate(
            ['name' => 'Om Traders', 'type' => PartyType::Client],
            ['contact_person' => 'Anil Gupta', 'phone' => '9812345670', 'city' => 'Jaipur', 'is_active' => true]
        );
        $shreePlastics = Party::query()->firstOrCreate(
            ['name' => 'Shree Plastics', 'type' => PartyType::Supplier],
            ['contact_person' => 'Meena Jain', 'phone' => '9876501234', 'city' => 'Kota', 'is_active' => true]
        );

        $mohan = DeliveryPerson::query()->firstOrCreate(
            ['name' => 'Mohan Lal'],
            ['phone' => '9811122233', 'vehicle_number' => 'RJ14 AB 1234', 'is_active' => true]
        );
        $mohan->houses()->sync([$mainHouse->id, $house2->id]);

        $sunilDriver = DeliveryPerson::query()->firstOrCreate(
            ['name' => 'Sunil Verma'],
            ['phone' => '9822233344', 'vehicle_number' => 'RJ14 CD 5678', 'is_active' => true]
        );
        $sunilDriver->houses()->sync([$house3->id]);

        if (Receipt::query()->exists()) {
            return;
        }

        $r231 = Receipt::query()->create([
            'receipt_number' => 'R-0231',
            'house_id' => $mainHouse->id,
            'supplier_id' => $shreePlastics->id,
            'delivery_person_id' => $mohan->id,
            'vehicle_number' => 'RJ14 AB 1234',
            'received_at' => now()->subDays(3),
            'created_by' => $ramesh->id,
        ]);

        $r232 = Receipt::query()->create([
            'receipt_number' => 'R-0232',
            'house_id' => $house2->id,
            'supplier_id' => $shreePlastics->id,
            'delivery_person_id' => $mohan->id,
            'vehicle_number' => 'RJ14 AB 1234',
            'received_at' => now()->subDays(2),
            'created_by' => $ramesh->id,
        ]);

        $r233 = Receipt::query()->create([
            'receipt_number' => 'R-0233',
            'house_id' => $house3->id,
            'supplier_id' => $shreePlastics->id,
            'delivery_person_id' => $sunilDriver->id,
            'vehicle_number' => 'RJ14 CD 5678',
            'received_at' => now()->subDays(2),
            'created_by' => $sunil->id,
        ]);

        // Main House: 1120.0 + 600.5 - 300.0 (B-77) - 80.0 (M-310) = 1340.5 kg
        $slip1040 = Slip::query()->create([
            'slip_number' => '1040',
            'receipt_id' => $r231->id,
            'house_id' => $mainHouse->id,
            'product_id' => $poly->id,
            'product_variant_id' => $poly2mm->id,
            'colour_id' => $poly2mmWhite->id,
            'qty' => 85,
            'gross_weight' => 1130.000,
            'tare_weight' => 10.000,
            'net_weight' => 1120.000,
            'approved_weight' => 1120.000,
            'consumed_weight' => 300.000,
            'status' => SlipStatus::Approved,
            'qr_payload' => 'SD-SLIP:1040',
            'created_by' => $ramesh->id,
            'decided_by' => $neha->id,
            'decided_at' => now()->subDays(2),
            'created_at' => now()->subDays(3),
        ]);

        $slip1041 = Slip::query()->create([
            'slip_number' => '1041',
            'receipt_id' => $r231->id,
            'house_id' => $mainHouse->id,
            'product_id' => $pvc->id,
            'product_variant_id' => $pvc1m->id,
            'colour_id' => $pvc1mBlack->id,
            'qty' => 24,
            'gross_weight' => 608.000,
            'tare_weight' => 7.500,
            'net_weight' => 600.500,
            'approved_weight' => 600.500,
            'status' => SlipStatus::Approved,
            'qr_payload' => 'SD-SLIP:1041',
            'created_by' => $ramesh->id,
            'decided_by' => $anil->id,
            'decided_at' => now()->subDays(2),
            'created_at' => now()->subDays(3),
        ]);

        // House 2: 980.0 kg
        $slip1042 = Slip::query()->create([
            'slip_number' => '1042',
            'receipt_id' => $r232->id,
            'house_id' => $house2->id,
            'product_id' => $poly->id,
            'product_variant_id' => $poly3mm->id,
            'colour_id' => $poly3mmBlue->id,
            'qty' => 40,
            'gross_weight' => 988.000,
            'tare_weight' => 8.000,
            'net_weight' => 980.000,
            'approved_weight' => 980.000,
            'status' => SlipStatus::Approved,
            'qr_payload' => 'SD-SLIP:1042',
            'created_by' => $ramesh->id,
            'decided_by' => $neha->id,
            'decided_at' => now()->subDays(2),
            'created_at' => now()->subDays(2),
        ]);

        // House 3: 2090.0 - 200.0 (M-311) = 1890.0 kg
        $slip1044 = Slip::query()->create([
            'slip_number' => '1044',
            'receipt_id' => $r233->id,
            'house_id' => $house3->id,
            'product_id' => $pvc->id,
            'product_variant_id' => $pvc1m->id,
            'colour_id' => $pvc1mBlack->id,
            'qty' => 80,
            'gross_weight' => 2105.000,
            'tare_weight' => 15.000,
            'net_weight' => 2090.000,
            'approved_weight' => 2090.000,
            'status' => SlipStatus::Approved,
            'qr_payload' => 'SD-SLIP:1044',
            'created_by' => $sunil->id,
            'decided_by' => $neha->id,
            'decided_at' => now()->subDays(2),
            'created_at' => now()->subDays(2),
        ]);

        // Pending & On-hold & Rejected slips
        Slip::query()->create([
            'slip_number' => '1043',
            'receipt_id' => $r231->id,
            'house_id' => $mainHouse->id,
            'product_id' => $poly->id,
            'product_variant_id' => $poly2mm->id,
            'colour_id' => $poly2mmWhite->id,
            'qty' => 20,
            'gross_weight' => 125.000,
            'tare_weight' => 4.500,
            'net_weight' => 120.500,
            'status' => SlipStatus::Pending,
            'qr_payload' => 'SD-SLIP:1043',
            'created_by' => $ramesh->id,
            'created_at' => now()->subDays(3),
        ]);

        Slip::query()->create([
            'slip_number' => '1047',
            'receipt_id' => $r232->id,
            'house_id' => $mainHouse->id,
            'product_id' => $pvc->id,
            'product_variant_id' => $pvc1m->id,
            'colour_id' => $pvc1mBlack->id,
            'qty' => 12,
            'gross_weight' => 83.000,
            'tare_weight' => 3.000,
            'net_weight' => 80.000,
            'status' => SlipStatus::Pending,
            'qr_payload' => 'SD-SLIP:1047',
            'created_by' => $ramesh->id,
            'created_at' => now()->subDays(2),
        ]);

        Slip::query()->create([
            'slip_number' => '1051',
            'receipt_id' => $r232->id,
            'house_id' => $house2->id,
            'product_id' => $poly->id,
            'product_variant_id' => $poly3mm->id,
            'colour_id' => $poly3mmBlue->id,
            'qty' => 10,
            'gross_weight' => 67.000,
            'tare_weight' => 3.000,
            'net_weight' => 64.000,
            'status' => SlipStatus::OnHold,
            'approved_weight' => 0.000,
            'held_weight' => 64.000,
            'qr_payload' => 'SD-SLIP:1051',
            'created_by' => $ramesh->id,
            'decided_by' => $anil->id,
            'decided_at' => now()->subDay(),
            'decision_reason' => 'Moisture check on arrival',
            'created_at' => now()->subDay(),
        ]);

        Slip::query()->create([
            'slip_number' => '1038',
            'receipt_id' => $r231->id,
            'house_id' => $mainHouse->id,
            'product_id' => $poly->id,
            'product_variant_id' => $poly2mm->id,
            'colour_id' => $poly2mmBlue->id,
            'qty' => 8,
            'gross_weight' => 45.000,
            'tare_weight' => 2.000,
            'net_weight' => 43.000,
            'rejected_weight' => 43.000,
            'status' => SlipStatus::Rejected,
            'qr_payload' => 'SD-SLIP:1038',
            'created_by' => $ramesh->id,
            'decided_by' => $neha->id,
            'decided_at' => now()->subDays(2),
            'decision_reason' => 'Damaged roll edges on arrival',
            'created_at' => now()->subDays(4),
        ]);

        StockLedgerEntry::query()->create([
            'house_id' => $mainHouse->id,
            'floor' => DepartmentCode::BottomFloor->value,
            'product_id' => $poly->id,
            'product_variant_id' => $poly2mm->id,
            'colour_id' => $poly2mmWhite->id,
            'entry_type' => LedgerEntryType::In,
            'qty_delta' => 85,
            'weight_delta' => 1120.000,
            'running_balance_weight' => 1120.000,
            'reference_type' => 'slip',
            'reference_id' => $slip1040->id,
            'reference_code' => 'Slip #1040',
            'actor_id' => $neha->id,
            'occurred_at' => now()->subDays(2),
        ]);

        StockLedgerEntry::query()->create([
            'house_id' => $mainHouse->id,
            'floor' => DepartmentCode::BottomFloor->value,
            'product_id' => $pvc->id,
            'product_variant_id' => $pvc1m->id,
            'colour_id' => $pvc1mBlack->id,
            'entry_type' => LedgerEntryType::In,
            'qty_delta' => 24,
            'weight_delta' => 600.500,
            'running_balance_weight' => 1720.500,
            'reference_type' => 'slip',
            'reference_id' => $slip1041->id,
            'reference_code' => 'Slip #1041',
            'actor_id' => $anil->id,
            'occurred_at' => now()->subDays(2),
        ]);

        StockLedgerEntry::query()->create([
            'house_id' => $house2->id,
            'floor' => DepartmentCode::BottomFloor->value,
            'product_id' => $poly->id,
            'product_variant_id' => $poly3mm->id,
            'colour_id' => $poly3mmBlue->id,
            'entry_type' => LedgerEntryType::In,
            'qty_delta' => 40,
            'weight_delta' => 980.000,
            'running_balance_weight' => 980.000,
            'reference_type' => 'slip',
            'reference_id' => $slip1042->id,
            'reference_code' => 'Slip #1042',
            'actor_id' => $neha->id,
            'occurred_at' => now()->subDays(2),
        ]);

        StockLedgerEntry::query()->create([
            'house_id' => $house3->id,
            'floor' => DepartmentCode::BottomFloor->value,
            'product_id' => $pvc->id,
            'product_variant_id' => $pvc1m->id,
            'colour_id' => $pvc1mBlack->id,
            'entry_type' => LedgerEntryType::In,
            'qty_delta' => 80,
            'weight_delta' => 2090.000,
            'running_balance_weight' => 2090.000,
            'reference_type' => 'slip',
            'reference_id' => $slip1044->id,
            'reference_code' => 'Slip #1044',
            'actor_id' => $neha->id,
            'occurred_at' => now()->subDays(2),
        ]);

        $batch77 = MixBatch::query()->create([
            'batch_number' => 'B-77',
            'house_id' => $mainHouse->id,
            'destination_type' => 'top_floor',
            'target_department_id' => $topDept->id,
            'total_used_weight' => 300.000,
            'output_weight' => 294.000,
            'wastage_weight' => 6.000,
            'wastage_percent' => 2.00,
            'qr_payload' => 'SD-BATCH:B-77',
            'created_by' => $ramesh->id,
            'mixed_at' => now()->subDay(),
        ]);
        $batch77->slips()->attach($slip1040->id, ['weight_used' => 300.000, 'qty_used' => 15]);

        StockLedgerEntry::query()->create([
            'house_id' => $mainHouse->id,
            'floor' => DepartmentCode::BottomFloor->value,
            'product_id' => $poly->id,
            'product_variant_id' => $poly2mm->id,
            'colour_id' => $poly2mmWhite->id,
            'entry_type' => LedgerEntryType::Out,
            'qty_delta' => -15,
            'weight_delta' => -300.000,
            'running_balance_weight' => 1420.500,
            'reference_type' => 'mix_batch',
            'reference_id' => $batch77->id,
            'reference_code' => 'Batch B-77',
            'actor_id' => $ramesh->id,
            'occurred_at' => now()->subDay(),
        ]);

        $transferM310 = Transfer::query()->create([
            'memo_number' => 'M-310',
            'transfer_type' => TransferType::HouseTransfer,
            'from_house_id' => $mainHouse->id,
            'to_house_id' => $house2->id,
            'delivery_person_id' => $mohan->id,
            'product_id' => $poly->id,
            'product_variant_id' => $poly2mm->id,
            'colour_id' => $poly2mmWhite->id,
            'qty' => 10,
            'weight' => 80.000,
            'status' => TransferStatus::InTransit,
            'dispatched_at' => now()->subDays(2),
            'created_by' => $ramesh->id,
        ]);

        StockLedgerEntry::query()->create([
            'house_id' => $mainHouse->id,
            'floor' => DepartmentCode::BottomFloor->value,
            'product_id' => $poly->id,
            'product_variant_id' => $poly2mm->id,
            'colour_id' => $poly2mmWhite->id,
            'entry_type' => LedgerEntryType::Out,
            'qty_delta' => -10,
            'weight_delta' => -80.000,
            'running_balance_weight' => 1340.500,
            'reference_type' => 'transfer',
            'reference_id' => $transferM310->id,
            'reference_code' => 'Memo M-310',
            'actor_id' => $ramesh->id,
            'occurred_at' => now()->subDays(2),
        ]);

        $transferM311 = Transfer::query()->create([
            'memo_number' => 'M-311',
            'transfer_type' => TransferType::ClientSale,
            'from_house_id' => $house3->id,
            'client_id' => $omTraders->id,
            'delivery_person_id' => $mohan->id,
            'product_id' => $pvc->id,
            'product_variant_id' => $pvc1m->id,
            'colour_id' => $pvc1mBlack->id,
            'qty' => 12,
            'weight' => 200.000,
            'status' => TransferStatus::SentToClient,
            'dispatched_at' => now()->subDay(),
            'created_by' => $sunil->id,
        ]);

        StockLedgerEntry::query()->create([
            'house_id' => $house3->id,
            'floor' => DepartmentCode::BottomFloor->value,
            'product_id' => $pvc->id,
            'product_variant_id' => $pvc1m->id,
            'colour_id' => $pvc1mBlack->id,
            'entry_type' => LedgerEntryType::Out,
            'qty_delta' => -12,
            'weight_delta' => -200.000,
            'running_balance_weight' => 1890.000,
            'reference_type' => 'transfer',
            'reference_id' => $transferM311->id,
            'reference_code' => 'Memo M-311',
            'actor_id' => $sunil->id,
            'occurred_at' => now()->subDay(),
        ]);

        AuditLog::query()->create([
            'actor_id' => $neha->id,
            'actor_name' => $neha->name,
            'actor_role' => UserRole::SuperAdmin->value,
            'action' => 'approved_slip',
            'record_type' => 'slip',
            'record_id' => $slip1040->id,
            'record_label' => 'Slip #1040',
            'house_id' => $mainHouse->id,
            'summary' => 'Neha Joshi approved Slip #1040 (1,120.0 kg)',
            'before_values' => ['status' => 'pending', 'approved_weight' => '0.000 kg'],
            'after_values' => ['status' => 'approved', 'approved_weight' => '1120.000 kg'],
            'created_at' => now()->subDays(2),
        ]);
    }
}
