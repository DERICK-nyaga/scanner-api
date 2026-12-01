<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('linehaul_dispatches', function (Blueprint $table) {
            $table->id();
            $table->string('dispatch_reference')->unique(); // e.g. LH-20261108-8921
            $table->string('linehaul_company'); // e.g. G4S, Fargo Courier, Wells Fargo
            $table->string('linehaul_email')->nullable();
            $table->string('handover_person_name');
            $table->string('handover_person_phone');
            $table->string('otp_code', 6);
            $table->enum('status', ['pending_otp', 'verified', 'dispatched'])->default('pending_otp');
            $table->foreignId('created_by_user_id')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void {
        Schema::dropIfExists('linehaul_dispatches');
    }
};