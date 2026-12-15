<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('jumiapay_post_packages', function (Blueprint $table) {
            if (!Schema::hasColumn('jumiapay_post_packages', 'tracking_number')) {
                $table->string('tracking_number')->unique()->after('id');
            }
            if (!Schema::hasColumn('jumiapay_post_packages', 'customer_name')) {
                $table->string('customer_name')->nullable();
            }
            if (!Schema::hasColumn('jumiapay_post_packages', 'payment_method')) {
                $table->string('payment_method')->nullable();
            }
            if (!Schema::hasColumn('jumiapay_post_packages', 'hub_status')) {
                $table->string('hub_status')->nullable();
            }
            if (!Schema::hasColumn('jumiapay_post_packages', 'received_date')) {
                $table->date('received_date')->nullable();
            }
            if (!Schema::hasColumn('jumiapay_post_packages', 'explicit_aging')) {
                $table->integer('explicit_aging')->nullable();
            }
            if (!Schema::hasColumn('jumiapay_post_packages', 'notes')) {
                $table->text('notes')->nullable();
            }
            if (!Schema::hasColumn('jumiapay_post_packages', 'is_jumiapaypost')) {
                $table->boolean('is_jumiapaypost')->default(false);
            }
            if (!Schema::hasColumn('jumiapay_post_packages', 'report_sent')) {
                $table->boolean('report_sent')->default(false);
            }
            if (!Schema::hasColumn('jumiapay_post_packages', 'last_reported_at')) {
                $table->timestamp('last_reported_at')->nullable();
            }
        });
    }
    
    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('jumiapay_post_packages', function (Blueprint $table) {
            //
        });
    }
};
