<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('returned_packages')) {
            Schema::table('returned_packages', function (Blueprint $table) {
                if (!Schema::hasColumn('returned_packages', 'report_recipient')) {
                    $table->string('report_recipient')->nullable()->after('return_date');
                }

                if (!Schema::hasColumn('returned_packages', 'report_channel')) {
                    $table->string('report_channel', 20)->nullable()->after('report_recipient');
                }

                if (!Schema::hasColumn('returned_packages', 'report_sent_at')) {
                    $table->timestamp('report_sent_at')->nullable()->after('report_channel');
                }
            });
        }

        if (Schema::hasTable('return_pickups')) {
            Schema::table('return_pickups', function (Blueprint $table) {
                if (!Schema::hasColumn('return_pickups', 'assigned_by')) {
                    $table->foreignId('assigned_by')
                        ->nullable()
                        ->after('returned_package_id')
                        ->constrained('users')
                        ->nullOnDelete();
                }

                if (!Schema::hasColumn('return_pickups', 'verified_by')) {
                    $table->foreignId('verified_by')
                        ->nullable()
                        ->after('assigned_by')
                        ->constrained('users')
                        ->nullOnDelete();
                }

                if (!Schema::hasColumn('return_pickups', 'otp_hash')) {
                    $table->string('otp_hash')->nullable()->after('agent_id_details');
                }

                if (!Schema::hasColumn('return_pickups', 'otp_expires_at')) {
                    $table->timestamp('otp_expires_at')->nullable()->after('otp_hash');
                }

                if (!Schema::hasColumn('return_pickups', 'otp_sent_at')) {
                    $table->timestamp('otp_sent_at')->nullable()->after('otp_expires_at');
                }

                if (!Schema::hasColumn('return_pickups', 'otp_attempts')) {
                    $table->unsignedTinyInteger('otp_attempts')->default(0)->after('otp_sent_at');
                }

                if (!Schema::hasColumn('return_pickups', 'otp_verified_at')) {
                    $table->timestamp('otp_verified_at')->nullable()->after('otp_verified');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('returned_packages')) {
            Schema::table('returned_packages', function (Blueprint $table) {
                $columns = array_values(array_filter([
                    'report_recipient',
                    'report_channel',
                    'report_sent_at',
                ], fn (string $col) => Schema::hasColumn('returned_packages', $col)));

                if (!empty($columns)) {
                    $table->dropColumn($columns);
                }
            });
        }

        if (Schema::hasTable('return_pickups')) {
            Schema::table('return_pickups', function (Blueprint $table) {
                foreach (['assigned_by', 'verified_by'] as $fkCol) {
                    if (Schema::hasColumn('return_pickups', $fkCol)) {
                        try {
                            $table->dropForeign([$fkCol]);
                        } catch (\Throwable $e) {
                            // Ignore if foreign key does not exist
                        }
                    }
                }

                $columns = array_values(array_filter([
                    'assigned_by',
                    'verified_by',
                    'otp_hash',
                    'otp_expires_at',
                    'otp_sent_at',
                    'otp_attempts',
                    'otp_verified_at',
                ], fn (string $col) => Schema::hasColumn('return_pickups', $col)));

                if (!empty($columns)) {
                    $table->dropColumn($columns);
                }
            });
        }
    }
};