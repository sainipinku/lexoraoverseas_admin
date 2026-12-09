<?php

namespace App\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class SoftDeleteMigration
{
    /**
     * Add soft-delete column and index to a table only if they do not already exist.
     */
    public static function addColumnAndIndex(string $tableName, string $afterColumn = 'updated_at'): void
    {
        if (! Schema::hasColumn($tableName, 'deleted_at')) {
            Schema::table($tableName, function (Blueprint $table) use ($afterColumn): void {
                $table->softDeletes()->after($afterColumn);
            });
        }

        if (! Schema::hasIndex($tableName, ['deleted_at'])) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->index('deleted_at');
            });
        }
    }

    /**
     * Drop any deleted_at indexes and the deleted_at column if present.
     */
    public static function dropColumnAndIndex(string $tableName): void
    {
        foreach (Schema::getIndexes($tableName) as $index) {
            if (($index['columns'] ?? []) === ['deleted_at'] && ! empty($index['name'])) {
                $indexName = $index['name'];
                Schema::table($tableName, function (Blueprint $table) use ($indexName): void {
                    $table->dropIndex($indexName);
                });
            }
        }

        if (Schema::hasColumn($tableName, 'deleted_at')) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropSoftDeletes();
            });
        }
    }
}
