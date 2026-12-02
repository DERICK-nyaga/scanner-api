<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('incoming_packages', function (Blueprint $table) {
            $table->id();
            $table->string('station')->nullable();
            $table->string('tracking_number')->unique();
            $table->string('linehaul_id')->nullable();
            $table->string('courier_email')->nullable();
            $table->string('courier_phone')->nullable();
            $table->string('status')->default('Received at Station');
            $table->timestamp('arrival_date')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incoming_packages');
    }
};
