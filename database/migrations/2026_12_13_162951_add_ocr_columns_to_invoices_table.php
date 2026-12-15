<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            if (!Schema::hasColumn('invoices', 'ocr_text')) {
                $table->longText('ocr_text')->nullable()->after('text_content');
            }
            if (!Schema::hasColumn('invoices', 'ocr_status')) {
                $table->enum('ocr_status', ['not_applicable', 'pending', 'completed', 'failed'])
                      ->default('not_applicable')
                      ->after('ocr_text');
            }
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['ocr_text', 'ocr_status']);
        });
    }
};