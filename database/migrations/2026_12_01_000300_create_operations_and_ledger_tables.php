<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_number', 48)->unique();
            $table->foreignId('house_id')->constrained('houses')->restrictOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->foreignId('client_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->foreignId('delivery_person_id')->nullable()->constrained('delivery_persons')->nullOnDelete();
            $table->string('vehicle_number', 48)->nullable();
            $table->timestamp('received_at')->index();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->string('voice_note_path')->nullable();
            $table->string('idempotency_key', 96)->nullable();
            $table->timestamps();

            $table->unique(['created_by', 'idempotency_key'], 'receipts_actor_idempotency_unique');
            $table->index(['house_id', 'received_at']);
        });

        Schema::create('slips', function (Blueprint $table) {
            $table->id();
            $table->string('slip_number', 48)->unique();
            $table->foreignId('receipt_id')->constrained('receipts')->cascadeOnDelete();
            $table->foreignId('house_id')->constrained('houses')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('colour_id')->constrained('product_variant_colours')->restrictOnDelete();
            $table->unsignedInteger('qty')->default(0);
            $table->decimal('gross_weight', 12, 3);
            $table->decimal('tare_weight', 12, 3)->default(0);
            $table->decimal('net_weight', 12, 3);
            $table->decimal('approved_weight', 12, 3)->default(0);
            $table->decimal('held_weight', 12, 3)->default(0);
            $table->decimal('rejected_weight', 12, 3)->default(0);
            $table->decimal('consumed_weight', 12, 3)->default(0);
            $table->string('status', 24)->default('pending')->index();
            $table->string('qr_payload')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_reason')->nullable();
            $table->text('notes')->nullable();
            $table->string('voice_note_path')->nullable();
            $table->string('photo_path')->nullable();
            $table->string('idempotency_key', 96)->nullable();
            $table->timestamps();

            $table->unique(['created_by', 'idempotency_key'], 'slips_actor_idempotency_unique');
            $table->index(['status', 'created_at']);
            $table->index(['house_id', 'status']);
            $table->index(['product_id', 'product_variant_id', 'colour_id'], 'slips_pvc_index');
        });

        Schema::create('stock_ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('house_id')->constrained('houses')->restrictOnDelete();
            $table->string('floor', 32)->default('bottom_floor')->index();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('colour_id')->constrained('product_variant_colours')->restrictOnDelete();
            $table->string('entry_type', 24)->index(); // in | out | correction
            $table->integer('qty_delta')->default(0);
            $table->decimal('weight_delta', 12, 3);
            $table->decimal('running_balance_weight', 12, 3);
            $table->string('reference_type', 32);
            $table->unsignedBigInteger('reference_id');
            $table->string('reference_code', 64)->index();
            $table->text('reason')->nullable();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('occurred_at')->index();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['house_id', 'product_id', 'product_variant_id', 'colour_id', 'id'], 'ledger_stock_lookup_idx');
            $table->index(['reference_type', 'reference_id']);
        });

        Schema::create('mix_batches', function (Blueprint $table) {
            $table->id();
            $table->string('batch_number', 48)->unique();
            $table->foreignId('house_id')->constrained('houses')->restrictOnDelete();
            $table->string('destination_type', 32)->default('top_floor'); // top_floor | house
            $table->foreignId('destination_house_id')->nullable()->constrained('houses')->nullOnDelete();
            $table->foreignId('target_department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->decimal('total_used_weight', 12, 3);
            $table->decimal('output_weight', 12, 3);
            $table->decimal('wastage_weight', 12, 3);
            $table->decimal('wastage_percent', 5, 2)->default(0);
            $table->string('qr_payload')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('mixed_at')->index();
            $table->text('notes')->nullable();
            $table->string('idempotency_key', 96)->nullable();
            $table->timestamps();

            $table->unique(['created_by', 'idempotency_key'], 'mix_batches_actor_idempotency_unique');
            $table->index(['house_id', 'mixed_at']);
        });

        Schema::create('mix_batch_slips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mix_batch_id')->constrained('mix_batches')->cascadeOnDelete();
            $table->foreignId('slip_id')->constrained('slips')->restrictOnDelete();
            $table->decimal('weight_used', 12, 3);
            $table->unsignedInteger('qty_used')->default(0);
            $table->timestamps();

            $table->unique(['mix_batch_id', 'slip_id']);
        });

        Schema::create('transfers', function (Blueprint $table) {
            $table->id();
            $table->string('memo_number', 48)->unique();
            $table->string('transfer_type', 24)->index(); // house_transfer | client_sale
            $table->foreignId('from_house_id')->constrained('houses')->restrictOnDelete();
            $table->foreignId('to_house_id')->nullable()->constrained('houses')->nullOnDelete();
            $table->foreignId('client_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->foreignId('delivery_person_id')->nullable()->constrained('delivery_persons')->nullOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('colour_id')->constrained('product_variant_colours')->restrictOnDelete();
            $table->unsignedInteger('qty')->default(0);
            $table->decimal('weight', 12, 3);
            $table->string('status', 24)->default('in_transit')->index();
            $table->timestamp('dispatched_at')->index();
            $table->timestamp('confirmed_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->string('idempotency_key', 96)->nullable();
            $table->timestamps();

            $table->unique(['created_by', 'idempotency_key'], 'transfers_actor_idempotency_unique');
            $table->index(['status', 'dispatched_at']);
            $table->index(['to_house_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transfers');
        Schema::dropIfExists('mix_batch_slips');
        Schema::dropIfExists('mix_batches');
        Schema::dropIfExists('stock_ledger_entries');
        Schema::dropIfExists('slips');
        Schema::dropIfExists('receipts');
    }
};
