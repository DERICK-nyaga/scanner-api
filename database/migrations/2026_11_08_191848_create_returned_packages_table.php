<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        if (!Schema::hasTable('returned_packages')) {
            Schema::create('returned_packages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('linehaul_dispatch_id')->constrained('linehaul_dispatches')->onDelete('cascade');
                $table->string('package_code')->index();
                $table->timestamp('scanned_at');
                $table->timestamps();
            });
        }
    }

    public function down(): void {
        Schema::dropIfExists('returned_packages');
    }
};