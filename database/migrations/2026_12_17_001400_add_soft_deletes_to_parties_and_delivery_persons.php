<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parties', function (Blueprint $table) {
            $table->softDeletes()->after('is_active');
        });

        Schema::table('delivery_persons', function (Blueprint $table) {
            $table->softDeletes()->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('delivery_persons', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });

        Schema::table('parties', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
