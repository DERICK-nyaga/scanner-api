<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('station_payment_breakdowns', function (Blueprint $table) {
            $table->foreignId('payment_list_id')
                ->nullable()
                ->after('id')
                ->constrained('station_payment_lists')
                ->cascadeOnDelete();

            $table->string('payment_status', 20)->default('pending')->after('grand_total')->index(); // pending, paid
            $table->timestamp('paid_at')->nullable()->after('payment_status');
            $table->string('paid_by')->nullable()->after('paid_at');
        });
    }

    public function down(): void
    {
        Schema::table('station_payment_breakdowns', function (Blueprint $table) {
            $table->dropForeign(['payment_list_id']);
            $table->dropColumn(['payment_list_id', 'payment_status', 'paid_at', 'paid_by']);
        });
    }
};