<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('discrepancy_report_logs')) {
            Schema::create('discrepancy_report_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('station_id');
                $table->string('action', 32); // email | phone | log | csv_export
                $table->string('recipient')->nullable();
                $table->string('initiated_by')->nullable();
                $table->unsignedInteger('valid_scanned_count')->default(0);
                $table->unsignedInteger('missing_count')->default(0);
                $table->unsignedInteger('unexpected_count')->default(0);
                $table->unsignedInteger('filtered_invalid_count')->default(0);
                $table->json('missing_items')->nullable();
                $table->json('unexpected_items')->nullable();
                $table->json('filtered_invalid_scans')->nullable();
                $table->timestamp('recorded_at');
                $table->timestamps();

                $table->index(['station_id', 'recorded_at']);
                $table->index('action');
            });
        }

        $this->ensureStationForeignKey();
        $this->ensureIndexes();
    }

    public function down(): void
    {
        Schema::dropIfExists('discrepancy_report_logs');
    }

    private function ensureStationForeignKey(): void
    {
        if (
            ! Schema::hasTable('stations')
            || ! Schema::hasColumn('discrepancy_report_logs', 'station_id')
            || $this->foreignKeyExists('station_id')
        ) {
            return;
        }

        Schema::table('discrepancy_report_logs', function (Blueprint $table) {
            $table->foreign('station_id', 'discrepancy_report_logs_station_id_foreign')
                ->references('id')
                ->on('stations')
                ->cascadeOnDelete();
        });
    }

    private function ensureIndexes(): void
    {
        $compositeIndex = 'discrepancy_report_logs_station_id_recorded_at_index';
        $actionIndex = 'discrepancy_report_logs_action_index';

        if (
            Schema::hasColumn('discrepancy_report_logs', 'station_id')
            && Schema::hasColumn('discrepancy_report_logs', 'recorded_at')
            && ! $this->indexExists($compositeIndex)
        ) {
            Schema::table('discrepancy_report_logs', function (Blueprint $table) {
                $table->index(['station_id', 'recorded_at']);
            });
        }

        if (
            Schema::hasColumn('discrepancy_report_logs', 'action')
            && ! $this->indexExists($actionIndex)
        ) {
            Schema::table('discrepancy_report_logs', function (Blueprint $table) {
                $table->index('action');
            });
        }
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
            [$database, 'discrepancy_report_logs', $column]
        );

        return $row !== null;
    }

    private function indexExists(string $indexName): bool
    {
        $database = DB::getDatabaseName();

        $row = DB::selectOne(
            'SELECT INDEX_NAME
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = ?
               AND TABLE_NAME = ?
               AND INDEX_NAME = ?
             LIMIT 1',
            [$database, 'discrepancy_report_logs', $indexName]
        );

        return $row !== null;
    }
};