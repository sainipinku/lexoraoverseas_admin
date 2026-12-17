<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('machines', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('code', 48)->unique();
            $table->foreignId('house_id')->constrained('houses')->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->boolean('is_active')->default(true)->index();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('cutting_tasks', function (Blueprint $table) {
            $table->id();
            $table->string('task_number', 48)->unique();
            $table->string('qr_payload', 96)->nullable();
            $table->foreignId('house_id')->constrained('houses')->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->string('location_name', 64)->nullable();
            $table->foreignId('machine_id')->constrained('machines')->restrictOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();

            $table->foreignId('input_product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('input_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('input_colour_id')->constrained('product_variant_colours')->restrictOnDelete();
            $table->foreignId('source_slip_id')->nullable()->constrained('slips')->nullOnDelete();

            $table->foreignId('output_product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('output_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('output_colour_id')->constrained('product_variant_colours')->restrictOnDelete();

            $table->unsignedInteger('issued_qty')->default(0);
            $table->decimal('issued_weight', 12, 3);
            $table->unsignedInteger('consumed_qty')->default(0);
            $table->decimal('consumed_weight', 12, 3)->default(0);
            $table->unsignedInteger('output_qty')->default(0);
            $table->decimal('output_weight', 12, 3)->default(0);
            $table->unsignedInteger('balance_qty')->default(0);
            $table->decimal('balance_weight', 12, 3)->default(0);
            $table->decimal('wastage_weight', 12, 3)->default(0);
            $table->decimal('wastage_percent', 5, 2)->default(0);

            $table->string('status', 24)->default('pending')->index();
            $table->boolean('transferred_to_house_work')->default(false)->index();
            $table->timestamp('house_work_transferred_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->string('idempotency_key', 96)->nullable();
            $table->timestamps();

            $table->unique(['created_by', 'idempotency_key'], 'cutting_tasks_actor_idempotency_unique');
            $table->index(['house_id', 'status']);
            $table->index(['machine_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cutting_tasks');
        Schema::dropIfExists('machines');
    }
};
