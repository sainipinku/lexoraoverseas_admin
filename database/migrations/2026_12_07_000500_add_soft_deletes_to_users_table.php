<?php

use App\Support\SoftDeleteMigration;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        SoftDeleteMigration::addColumnAndIndex('users');
    }

    public function down(): void
    {
        SoftDeleteMigration::dropColumnAndIndex('users');
    }
};
