<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SoftDeleteMigrationIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_and_departments_soft_delete_migrations_succeed_when_deleted_at_already_exists(): void
    {
        $usersMigration = require database_path('migrations/2026_12_07_000500_add_soft_deletes_to_users_table.php');
        $departmentsMigration = require database_path('migrations/2026_12_07_000600_add_soft_deletes_to_departments_table.php');

        // Re-running up() when both column and index already exist must not throw duplicate column/index errors.
        $usersMigration->up();
        $departmentsMigration->up();

        $this->assertTrue(Schema::hasColumn('users', 'deleted_at'));
        $this->assertTrue(Schema::hasIndex('users', ['deleted_at']));
        $this->assertTrue(Schema::hasColumn('departments', 'deleted_at'));
        $this->assertTrue(Schema::hasIndex('departments', ['deleted_at']));

        // Simulate column already existing without the index (common manual alter scenario).
        if (Schema::hasIndex('users', 'users_deleted_at_index')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropIndex('users_deleted_at_index');
            });
        }

        $this->assertTrue(Schema::hasColumn('users', 'deleted_at'));
        $this->assertFalse(Schema::hasIndex('users', ['deleted_at']));

        $usersMigration->up();

        $this->assertTrue(Schema::hasIndex('users', ['deleted_at']));

        // Verify down() and up() cycle remains clean.
        $usersMigration->down();
        $this->assertFalse(Schema::hasColumn('users', 'deleted_at'));
        $usersMigration->up();
        $this->assertTrue(Schema::hasColumn('users', 'deleted_at'));
        $this->assertTrue(Schema::hasIndex('users', ['deleted_at']));
    }
}
