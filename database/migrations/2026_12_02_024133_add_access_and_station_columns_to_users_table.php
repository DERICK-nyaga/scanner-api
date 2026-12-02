<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('password')->index();
            }

            if (!Schema::hasColumn('users', 'revoked_at')) {
                $table->timestamp('revoked_at')->nullable()->after('is_active');
            }

            if (!Schema::hasColumn('users', 'current_station_id')) {
                $table->unsignedBigInteger('current_station_id')->nullable()->after('revoked_at')->index();
            }

            if (!Schema::hasColumn('users', 'pwa_installed_at')) {
                $table->timestamp('pwa_installed_at')->nullable()->after('current_station_id');
            }

            if (!Schema::hasColumn('users', 'last_seen_at')) {
                $table->timestamp('last_seen_at')->nullable()->after('pwa_installed_at')->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $columns = [
                'is_active',
                'revoked_at',
                'current_station_id',
                'pwa_installed_at',
                'last_seen_at',
            ];

            $existing = array_values(array_filter(
                $columns,
                fn (string $column) => Schema::hasColumn('users', $column)
            ));

            if (!empty($existing)) {
                $table->dropColumn($existing);
            }
        });
    }
};