<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('returned_packages', function (Blueprint $table) {
            $table->string('report_recipient')->nullable()->after('return_date');
            $table->string('report_channel', 16)->nullable()->after('report_recipient');
            $table->dateTime('report_sent_at')->nullable()->after('report_channel');
            $table->index(['station_id', 'report_sent_at'], 'returned_packages_station_report_sent_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('returned_packages', function (Blueprint $table) {
            $table->dropIndex('returned_packages_station_report_sent_index');
            $table->dropColumn(['report_recipient', 'report_channel', 'report_sent_at']);
        });
    }
};
