<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        // Table for dynamic linehaul/courier partners
        if (!Schema::hasTable('linehaul_companies')) {
            Schema::create('linehaul_companies', function (Blueprint $table) {
                $table->id();
                $table->string('name')->unique(); // e.g. G4S, Lakeland, Elegant, Kimcindy, BeeJohns
                $table->string('email');
                $table->string('phone')->nullable();
                $table->timestamps();
            });
        }

        // Update returned_packages to support batch tracking data
        Schema::table('returned_packages', function (Blueprint $table) {
            if (!Schema::hasColumn('returned_packages', 'station_id')) {
                $table->foreignId('station_id')->nullable()->constrained('stations')->onDelete('cascade');
            }
            if (!Schema::hasColumn('returned_packages', 'tracking_number')) {
                $table->string('tracking_number')->index();
            }
            if (!Schema::hasColumn('returned_packages', 'linehaul_id')) {
                $table->string('linehaul_id')->nullable();
            }
            if (!Schema::hasColumn('returned_packages', 'courier_email')) {
                $table->string('courier_email')->nullable();
            }
            if (!Schema::hasColumn('returned_packages', 'courier_phone')) {
                $table->string('courier_phone')->nullable();
            }
            if (!Schema::hasColumn('returned_packages', 'reason')) {
                $table->string('reason')->nullable();
            }
            if (!Schema::hasColumn('returned_packages', 'status')) {
                $table->string('status')->default('Pending Agent Pickup');
            }
            if (!Schema::hasColumn('returned_packages', 'return_date')) {
                $table->timestamp('return_date')->nullable();
            }
        });
    }

    public function down(): void {
        Schema::dropIfExists('linehaul_companies');
        
        Schema::table('returned_packages', function (Blueprint $table) {
            $table->dropColumn([
                'station_id', 'tracking_number', 'linehaul_id', 
                'courier_email', 'courier_phone', 'reason', 'status', 'return_date'
            ]);
        });
    }
};