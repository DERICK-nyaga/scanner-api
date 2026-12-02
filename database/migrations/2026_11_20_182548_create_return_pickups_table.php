<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('return_pickups')) {
            Schema::create('return_pickups', function (Blueprint $table) {
                $table->id();
                $table->foreignId('returned_package_id')
                    ->constrained('returned_packages')
                    ->cascadeOnDelete();
                $table->string('agent_name');
                $table->string('agent_phone', 50);
                $table->string('agent_id_details');
                $table->string('otp_code', 10);
                $table->boolean('otp_verified')->default(false);
                $table->timestamps();

                $table->index(['returned_package_id', 'otp_verified']);
            });

            return;
        }

        Schema::table('return_pickups', function (Blueprint $table) {
            if (!Schema::hasColumn('return_pickups', 'returned_package_id')) {
                $table->foreignId('returned_package_id')
                    ->after('id')
                    ->constrained('returned_packages')
                    ->cascadeOnDelete();
            }

            if (!Schema::hasColumn('return_pickups', 'agent_name')) {
                $table->string('agent_name')->after('returned_package_id');
            }

            if (!Schema::hasColumn('return_pickups', 'agent_phone')) {
                $table->string('agent_phone', 50)->after('agent_name');
            } else {
                $table->string('agent_phone', 50)->change();
            }

            if (!Schema::hasColumn('return_pickups', 'agent_id_details')) {
                $table->string('agent_id_details')->after('agent_phone');
            }

            if (!Schema::hasColumn('return_pickups', 'otp_code')) {
                $table->string('otp_code', 10)->after('agent_id_details');
            } else {
                $table->string('otp_code', 10)->change();
            }

            if (!Schema::hasColumn('return_pickups', 'otp_verified')) {
                $table->boolean('otp_verified')->default(false)->after('otp_code');
            }
        });

        if (
            Schema::hasColumn('return_pickups', 'returned_package_id')
            && Schema::hasColumn('return_pickups', 'otp_verified')
        ) {
            Schema::table('return_pickups', function (Blueprint $table) {
                try {
                    $table->index(['returned_package_id', 'otp_verified'], 'return_pickups_returned_package_id_otp_verified_index');
                } catch (\Throwable $e) {
                    // Ignore if index already exists
                }
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('return_pickups')) {
            return;
        }

        Schema::table('return_pickups', function (Blueprint $table) {
            try {
                $table->dropIndex('return_pickups_returned_package_id_otp_verified_index');
            } catch (\Throwable $e) {
                // Ignore if index does not exist
            }

            if (Schema::hasColumn('return_pickups', 'returned_package_id')) {
                try {
                    $table->dropForeign(['returned_package_id']);
                } catch (\Throwable $e) {
                    // Ignore if foreign key does not exist
                }
            }

            $columnsToDrop = array_values(array_filter([
                'returned_package_id',
                'agent_name',
                'agent_phone',
                'agent_id_details',
                'otp_code',
                'otp_verified',
            ], fn (string $col) => Schema::hasColumn('return_pickups', $col)));

            if (!empty($columnsToDrop)) {
                $table->dropColumn($columnsToDrop);
            }
        });
    }
};