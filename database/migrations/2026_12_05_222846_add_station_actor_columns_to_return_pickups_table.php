<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('return_pickups', function (Blueprint $table) {
            $table->foreignId('assigned_by_station_id')
                ->nullable()
                ->after('assigned_by')
                ->constrained('stations')
                ->nullOnDelete();

            $table->foreignId('verified_by_station_id')
                ->nullable()
                ->after('verified_by')
                ->constrained('stations')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('return_pickups', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assigned_by_station_id');
            $table->dropConstrainedForeignId('verified_by_station_id');
        });
    }
};