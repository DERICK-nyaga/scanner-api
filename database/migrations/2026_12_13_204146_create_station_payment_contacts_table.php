<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('station_payment_contacts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('station_id')->nullable()->index();
            $table->string('node_name')->index();
            $table->string('normalized_node_name')->index();
            $table->string('phone_number', 40)->index();
            $table->string('contact_person', 120)->nullable();
            $table->string('payment_method', 60)->default('M-PESA');
            $table->string('account_reference', 120)->nullable();
            $table->string('region', 100)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['station_id', 'normalized_node_name'], 'spc_station_norm_node_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('station_payment_contacts');
    }
};