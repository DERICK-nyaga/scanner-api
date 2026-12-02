<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('scan_logs', function (Blueprint $table) {
            if (!Schema::hasColumn('scan_logs', 'station_id')) {
                $table->unsignedBigInteger('station_id')->nullable()->after('id');
                $table->foreign('station_id')->references('id')->on('stations')->onDelete('cascade');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('scan_logs', function (Blueprint $table) {
            if (Schema::hasColumn('scan_logs', 'station_id')) {
                $table->dropForeign('scan_logs_station_id_foreign');
                $table->dropColumn('station_id');
            }
        });
    }
};
