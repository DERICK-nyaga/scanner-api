<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $hasAssignedStation = Schema::hasColumn('return_pickups', 'assigned_by_station_id');
        $hasVerifiedStation = Schema::hasColumn('return_pickups', 'verified_by_station_id');

        if (! $hasAssignedStation || ! $hasVerifiedStation) {
            Schema::table('return_pickups', function (Blueprint $table) use ($hasAssignedStation, $hasVerifiedStation) {
                if (! $hasAssignedStation) {
                    $col = $table->foreignId('assigned_by_station_id')->nullable();
                    if (Schema::hasColumn('return_pickups', 'assigned_by')) {
                        $col->after('assigned_by');
                    }
                }

                if (! $hasVerifiedStation) {
                    $col = $table->foreignId('verified_by_station_id')->nullable();
                    if (Schema::hasColumn('return_pickups', 'verified_by')) {
                        $col->after('verified_by');
                    }
                }
            });
        }

        $this->ensureStationForeignKey('assigned_by_station_id', 'return_pickups_assigned_by_station_id_foreign');
        $this->ensureStationForeignKey('verified_by_station_id', 'return_pickups_verified_by_station_id_foreign');
    }

    public function down(): void
    {
        $this->dropForeignKeyIfExists('assigned_by_station_id', 'return_pickups_assigned_by_station_id_foreign');
        $this->dropForeignKeyIfExists('verified_by_station_id', 'return_pickups_verified_by_station_id_foreign');

        $columnsToDrop = array_values(array_filter(
            ['assigned_by_station_id', 'verified_by_station_id'],
            fn (string $column) => Schema::hasColumn('return_pickups', $column)
        ));

        if ($columnsToDrop !== []) {
            Schema::table('return_pickups', function (Blueprint $table) use ($columnsToDrop) {
                $table->dropColumn($columnsToDrop);
            });
        }
    }

    private function ensureStationForeignKey(string $column, string $constraintName): void
    {
        if (! Schema::hasTable('stations') || ! Schema::hasColumn('return_pickups', $column)) {
            return;
        }

        if ($this->foreignKeyExists($column)) {
            return;
        }

        Schema::table('return_pickups', function (Blueprint $table) use ($column, $constraintName) {
            $table->foreign($column, $constraintName)
                ->references('id')
                ->on('stations')
                ->nullOnDelete();
        });
    }

    private function dropForeignKeyIfExists(string $column, string $constraintName): void
    {
        if (! Schema::hasColumn('return_pickups', $column) || ! $this->foreignKeyExists($column)) {
            return;
        }

        Schema::table('return_pickups', function (Blueprint $table) use ($constraintName) {
            $table->dropForeign($constraintName);
        });
    }

    private function foreignKeyExists(string $column): bool
    {
        $database = DB::getDatabaseName();

        $row = DB::selectOne(
            'SELECT CONSTRAINT_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = ?
               AND TABLE_NAME = ?
               AND COLUMN_NAME = ?
               AND REFERENCED_TABLE_NAME IS NOT NULL
             LIMIT 1',
            [$database, 'return_pickups', $column]
        );

        return $row !== null;
    }
};