<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name');
            $table->string('actor_role', 32);
            $table->string('action', 64)->index();
            $table->string('record_type', 48)->index();
            $table->unsignedBigInteger('record_id')->nullable();
            $table->string('record_label', 96)->index();
            $table->foreignId('house_id')->nullable()->constrained('houses')->nullOnDelete();
            $table->string('summary');
            $table->json('before_values')->nullable();
            $table->json('after_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['record_type', 'record_id', 'created_at'], 'audit_record_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
