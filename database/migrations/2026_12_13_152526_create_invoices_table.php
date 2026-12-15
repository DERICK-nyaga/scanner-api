<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('station_id')->constrained('stations')->cascadeOnDelete();
            $table->string('invoice_number')->nullable()->index();
            $table->enum('input_type', ['image', 'text'])->default('image');
            $table->text('text_content')->nullable();
            $table->longText('ocr_text')->nullable();
            $table->enum('ocr_status', ['not_applicable', 'pending', 'completed', 'failed'])
                  ->default('not_applicable');
            $table->string('file_path')->nullable();
            $table->string('original_filename')->nullable();
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};