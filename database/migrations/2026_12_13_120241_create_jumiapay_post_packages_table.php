<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('jumiapay_post_packages')) {
            Schema::create('jumiapay_post_packages', function (Blueprint $table) {
                $table->id();
                $table->string('tracking_number')->unique();
                $table->string('customer_name')->nullable();
                $table->string('payment_method')->nullable();
                $table->string('hub_status')->nullable();
                $table->date('received_date')->nullable();
                $table->integer('explicit_aging')->nullable();
                $table->text('notes')->nullable();
                $table->boolean('is_jumiapaypost')->default(false);
                $table->boolean('report_sent')->default(false);
                $table->timestamp('last_reported_at')->nullable();
                $table->timestamps();
            });

            return;
        }

        $columns = [
            'tracking_number' => fn (Blueprint $table) => $table->string('tracking_number')->unique()->after('id'),
            'customer_name' => fn (Blueprint $table) => $table->string('customer_name')->nullable(),
            'payment_method' => fn (Blueprint $table) => $table->string('payment_method')->nullable(),
            'hub_status' => fn (Blueprint $table) => $table->string('hub_status')->nullable(),
            'received_date' => fn (Blueprint $table) => $table->date('received_date')->nullable(),
            'explicit_aging' => fn (Blueprint $table) => $table->integer('explicit_aging')->nullable(),
            'notes' => fn (Blueprint $table) => $table->text('notes')->nullable(),
            'is_jumiapaypost' => fn (Blueprint $table) => $table->boolean('is_jumiapaypost')->default(false),
            'report_sent' => fn (Blueprint $table) => $table->boolean('report_sent')->default(false),
            'last_reported_at' => fn (Blueprint $table) => $table->timestamp('last_reported_at')->nullable(),
        ];

        $missing = array_filter(
            $columns,
            fn ($callback, string $column) => ! Schema::hasColumn('jumiapay_post_packages', $column),
            ARRAY_FILTER_USE_BOTH
        );

        if ($missing !== []) {
            Schema::table('jumiapay_post_packages', function (Blueprint $table) use ($missing) {
                foreach ($missing as $callback) {
                    $callback($table);
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('jumiapay_post_packages');
    }
};