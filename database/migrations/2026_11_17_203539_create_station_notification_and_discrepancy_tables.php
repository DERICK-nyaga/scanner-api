<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Update Stations table to include contact info if not already present
        if (Schema::hasTable('stations')) {
            Schema::table('stations', function (Blueprint $table) {
                if (!Schema::hasColumn('stations', 'manager_name')) {
                    $table->string('manager_name')->nullable()->after('unique_identifier');
                }
                if (!Schema::hasColumn('stations', 'manager_phone')) {
                    $table->string('manager_phone', 30)->nullable()->after('manager_name');
                }
                if (!Schema::hasColumn('stations', 'manager_email')) {
                    $table->string('manager_email')->nullable()->after('manager_phone');
                }
            });
        }

        // 2. Discrepancy Session Reports Table (Summary of a completed scan session)
        if (!Schema::hasTable('station_discrepancy_reports')) {
            Schema::create('station_discrepancy_reports', function (Blueprint $table) {
                $table->id();
                $table->foreignId('station_id')->constrained('stations')->cascadeOnDelete();
                $table->unsignedInteger('total_scanned')->default(0);
                $table->unsignedInteger('total_expected')->default(0);
                $table->unsignedInteger('missing_count')->default(0);
                $table->unsignedInteger('unexpected_count')->default(0);
                $table->enum('status', ['pending', 'dispatched', 'acknowledged'])->default('dispatched');
                $table->timestamp('reported_at');
                $table->timestamps();
            });
        }

        // 3. Item-Level Discrepancy Logs (Tracks exact missing/unexpected tracking codes)
        if (!Schema::hasTable('station_discrepancy_items')) {
            Schema::create('station_discrepancy_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('report_id')->constrained('station_discrepancy_reports')->cascadeOnDelete();
                $table->string('tracking_number', 100);
                $table->enum('discrepancy_type', ['missing', 'unexpected']);
                $table->string('hub')->nullable();
                $table->timestamps();

                $table->index(['report_id', 'discrepancy_type']);
            });
        }

        // 4. Notification History Table (Logs SMS/Email delivery attempts and statuses)
        if (!Schema::hasTable('station_notification_logs')) {
            Schema::create('station_notification_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('station_id')->constrained('stations')->cascadeOnDelete();
                $table->foreignId('report_id')->nullable()->constrained('station_discrepancy_reports')->nullOnDelete();
                $table->enum('channel', ['sms', 'email', 'in_app'])->default('sms');
                $table->string('recipient', 100); // phone number or email
                $table->text('message_body');
                $table->enum('status', ['queued', 'sent', 'failed'])->default('queued');
                $table->string('provider_reference_id')->nullable(); // e.g., Africa's Talking / Twilio message ID
                $table->text('provider_response')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('station_notification_logs');
        Schema::dropIfExists('station_discrepancy_items');
        Schema::dropIfExists('station_discrepancy_reports');

        if (Schema::hasTable('stations')) {
            $columnsToDrop = array_values(array_filter(
                ['manager_name', 'manager_phone', 'manager_email'],
                fn (string $column) => Schema::hasColumn('stations', $column)
            ));

            if (!empty($columnsToDrop)) {
                Schema::table('stations', function (Blueprint $table) use ($columnsToDrop) {
                    $table->dropColumn($columnsToDrop);
                });
            }
        }
    }
};