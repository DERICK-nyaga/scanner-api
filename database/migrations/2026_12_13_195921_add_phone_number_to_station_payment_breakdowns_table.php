<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('station_payment_breakdowns', function (Blueprint $table) {
            $table->string('phone_number', 40)->nullable()->after('node_name')->index();
        });
    }

    public function down(): void
    {
        Schema::table('station_payment_breakdowns', function (Blueprint $table) {
            $table->dropColumn('phone_number');
        });
    }
};