<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_ledger_entries', function (Blueprint $table) {
            $table->foreignId('department_id')->nullable()->after('floor')->constrained('departments')->nullOnDelete();
            $table->string('location_name', 64)->nullable()->after('department_id')->index();
            $table->string('stock_bucket', 24)->default('raw')->after('location_name')->index();
            $table->decimal('unit_cost', 12, 2)->nullable()->after('running_balance_weight');
        });

        Schema::table('receipts', function (Blueprint $table) {
            $table->foreignId('department_id')->nullable()->after('house_id')->constrained('departments')->nullOnDelete();
            $table->string('location_name', 64)->nullable()->after('department_id');
            $table->string('receipt_purpose', 24)->default('purchase')->after('location_name')->index();
            $table->string('purchase_reference', 64)->nullable()->after('receipt_purpose');
            $table->date('purchase_date')->nullable()->after('purchase_reference');
            $table->boolean('is_sample')->default(false)->after('purchase_date');
            $table->string('sample_reference', 64)->nullable()->after('is_sample');
        });

        Schema::table('slips', function (Blueprint $table) {
            $table->foreignId('department_id')->nullable()->after('house_id')->constrained('departments')->nullOnDelete();
            $table->string('location_name', 64)->nullable()->after('department_id');
        });

        Schema::table('transfers', function (Blueprint $table) {
            $table->foreignId('from_department_id')->nullable()->after('from_house_id')->constrained('departments')->nullOnDelete();
            $table->foreignId('to_department_id')->nullable()->after('to_house_id')->constrained('departments')->nullOnDelete();
            $table->string('from_location', 64)->nullable()->after('from_department_id');
            $table->string('to_location', 64)->nullable()->after('to_department_id');
            $table->string('stock_bucket', 24)->default('raw')->after('to_location');
            $table->boolean('is_sample')->default(false)->after('stock_bucket');
            $table->string('external_recipient_name', 120)->nullable()->after('client_id');
        });
    }

    public function down(): void
    {
        Schema::table('transfers', function (Blueprint $table) {
            $table->dropForeign(['from_department_id']);
            $table->dropForeign(['to_department_id']);
            $table->dropColumn([
                'from_department_id',
                'to_department_id',
                'from_location',
                'to_location',
                'stock_bucket',
                'is_sample',
                'external_recipient_name',
            ]);
        });

        Schema::table('slips', function (Blueprint $table) {
            $table->dropForeign(['department_id']);
            $table->dropColumn(['department_id', 'location_name']);
        });

        Schema::table('receipts', function (Blueprint $table) {
            $table->dropForeign(['department_id']);
            $table->dropIndex(['receipt_purpose']);
            $table->dropColumn([
                'department_id',
                'location_name',
                'receipt_purpose',
                'purchase_reference',
                'purchase_date',
                'is_sample',
                'sample_reference',
            ]);
        });

        Schema::table('stock_ledger_entries', function (Blueprint $table) {
            $table->dropForeign(['department_id']);
            $table->dropIndex(['location_name']);
            $table->dropIndex(['stock_bucket']);
            $table->dropColumn(['department_id', 'location_name', 'stock_bucket', 'unit_cost']);
        });
    }
};
