<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('station_payment_lists', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('station_id')->nullable()->index();
            $table->string('title')->index();
            $table->date('list_month')->index(); // e.g., 2026-11-01 for November 2026
            $table->string('upload_date', 20); // d/m/Y format, e.g., 05/12/2026
            $table->timestamp('uploaded_at')->nullable();
            $table->string('source_type', 20); // xlsx, csv, pdf, image
            $table->string('status', 20)->default('pending')->index(); // pending, partially_paid, paid
            $table->json('hidden_columns')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('station_payment_lists');
    }
};