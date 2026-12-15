<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->json('extracted_keywords')->nullable()->after('ocr_text');
            $table->enum('payment_status', ['pending', 'paid'])->default('pending')->index()->after('ocr_status');
            $table->text('payment_message')->nullable()->after('payment_status');
            $table->timestamp('paid_at')->nullable()->after('payment_message');
            $table->unsignedBigInteger('paid_by')->nullable()->after('paid_at');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn([
                'extracted_keywords',
                'payment_status',
                'payment_message',
                'paid_at',
                'paid_by',
            ]);
        });
    }
};