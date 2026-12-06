<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discrepancy_report_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('station_id')->constrained('stations')->cascadeOnDelete();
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

    public function down(): void
    {
        Schema::dropIfExists('discrepancy_report_logs');
    }
};