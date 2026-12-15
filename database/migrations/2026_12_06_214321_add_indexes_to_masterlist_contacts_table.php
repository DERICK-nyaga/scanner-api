<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('masterlist_contacts')) {
            return;
        }

        Schema::table('masterlist_contacts', function (Blueprint $table) {
            if (
                Schema::hasColumn('masterlist_contacts', 'sms_status') &&
                Schema::hasColumn('masterlist_contacts', 'sent_at') &&
                Schema::hasColumn('masterlist_contacts', 'phone') &&
                !$this->indexExists('masterlist_contacts', 'mc_sent_today_phone_idx')
            ) {
                $table->index(['sms_status', 'sent_at', 'phone'], 'mc_sent_today_phone_idx');
            }

            if (
                Schema::hasColumn('masterlist_contacts', 'sms_campaign_id') &&
                Schema::hasColumn('masterlist_contacts', 'is_archived') &&
                Schema::hasColumn('masterlist_contacts', 'eligibility_status') &&
                Schema::hasColumn('masterlist_contacts', 'sms_status') &&
                !$this->indexExists('masterlist_contacts', 'mc_campaign_active_status_idx')
            ) {
                $table->index(
                    ['sms_campaign_id', 'is_archived', 'eligibility_status', 'sms_status'],
                    'mc_campaign_active_status_idx'
                );
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('masterlist_contacts')) {
            return;
        }

        Schema::table('masterlist_contacts', function (Blueprint $table) {
            if ($this->indexExists('masterlist_contacts', 'mc_sent_today_phone_idx')) {
                $table->dropIndex('mc_sent_today_phone_idx');
            }

            if ($this->indexExists('masterlist_contacts', 'mc_campaign_active_status_idx')) {
                $table->dropIndex('mc_campaign_active_status_idx');
            }
        });
    }

    private function indexExists(string $table, string $indexName): bool
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            $database = DB::getDatabaseName();

            return DB::table('information_schema.statistics')
                ->where('table_schema', $database)
                ->where('table_name', $table)
                ->where('index_name', $indexName)
                ->exists();
        }

        if ($driver === 'pgsql') {
            return DB::table('pg_indexes')
                ->where('tablename', $table)
                ->where('indexname', $indexName)
                ->exists();
        }

        if ($driver === 'sqlite') {
            $safeTable = str_replace("'", "''", $table);
            $safeIndex = str_replace("'", "''", $indexName);

            return (bool) DB::selectOne(
                "SELECT 1 FROM pragma_index_list('{$safeTable}') WHERE name = '{$safeIndex}' LIMIT 1"
            );
        }

        return false;
    }
};