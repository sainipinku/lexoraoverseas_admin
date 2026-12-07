<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('code', 48)->unique();
            $table->string('name');
            $table->string('counting_unit', 24)->default('kg');
            $table->boolean('is_active')->default(true)->index();
            $table->timestamp('last_imported_at')->nullable();
            $table->timestamps();
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['product_id', 'name']);
        });

        Schema::create('product_variant_colours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['product_variant_id', 'name']);
        });

        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->string('filename');
            $table->json('headers')->nullable();
            $table->json('column_mapping')->nullable();
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('new_count')->default(0);
            $table->unsignedInteger('update_count')->default(0);
            $table->unsignedInteger('problem_count')->default(0);
            $table->string('status', 24)->default('uploaded')->index();
            $table->longText('raw_rows_payload')->nullable();
            $table->longText('preview_payload')->nullable();
            $table->longText('error_rows_payload')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('parties', function (Blueprint $table) {
            $table->id();
            $table->string('type', 16)->index(); // client | supplier
            $table->string('name');
            $table->string('contact_person')->nullable();
            $table->string('phone', 32)->nullable()->index();
            $table->string('city', 96)->nullable();
            $table->text('address')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();

            $table->index(['type', 'is_active']);
        });

        Schema::create('delivery_persons', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone', 32)->nullable()->index();
            $table->string('vehicle_number', 48)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('delivery_person_house', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_person_id')->constrained('delivery_persons')->cascadeOnDelete();
            $table->foreignId('house_id')->constrained('houses')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['delivery_person_id', 'house_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_person_house');
        Schema::dropIfExists('delivery_persons');
        Schema::dropIfExists('parties');
        Schema::dropIfExists('import_batches');
        Schema::dropIfExists('product_variant_colours');
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('products');
    }
};
