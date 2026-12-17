<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('product_stage', 24)->default('raw_material')->after('name')->index();
            $table->string('agreed_identifier', 64)->nullable()->unique()->after('code');
            $table->decimal('cost_rate', 12, 2)->default(0)->after('counting_unit');
        });

        Schema::table('product_variant_colours', function (Blueprint $table) {
            $table->string('sku_code', 64)->nullable()->unique()->after('name');
            $table->decimal('cost_rate', 12, 2)->nullable()->after('sku_code');
        });

        Schema::create('product_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('parent_variant_id')->nullable()->constrained('product_variants')->cascadeOnDelete();
            $table->foreignId('parent_colour_id')->nullable()->constrained('product_variant_colours')->cascadeOnDelete();
            $table->foreignId('component_product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('component_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->foreignId('component_colour_id')->nullable()->constrained('product_variant_colours')->nullOnDelete();
            $table->decimal('required_qty', 12, 3)->default(0);
            $table->decimal('required_weight', 12, 3)->default(0);
            $table->decimal('wastage_percent', 5, 2)->default(0);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['parent_product_id', 'parent_variant_id', 'parent_colour_id'], 'bom_parent_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_components');

        Schema::table('product_variant_colours', function (Blueprint $table) {
            $table->dropUnique(['sku_code']);
            $table->dropColumn(['sku_code', 'cost_rate']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['agreed_identifier']);
            $table->dropIndex(['product_stage']);
            $table->dropColumn(['product_stage', 'agreed_identifier', 'cost_rate']);
        });
    }
};
