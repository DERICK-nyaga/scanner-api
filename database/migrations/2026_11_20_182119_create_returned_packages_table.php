<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('returned_packages')) {
            Schema::create('returned_packages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('station_id')
                    ->nullable()
                    ->constrained('stations')
                    ->nullOnDelete();
                $table->string('tracking_number')->unique();
                $table->string('linehaul_id')->nullable();
                $table->string('courier_phone', 50)->nullable();
                $table->string('reason')->nullable();
                $table->text('note')->nullable();
                $table->string('status')->default('Dispatched to Linehaul');
                $table->dateTime('return_date')->nullable();
                $table->timestamps();

                $table->index(['station_id', 'status']);
            });

            return;
        }

        Schema::table('returned_packages', function (Blueprint $table) {
            if (!Schema::hasColumn('returned_packages', 'station_id')) {
                $table->foreignId('station_id')
                    ->nullable()
                    ->after('id')
                    ->constrained('stations')
                    ->nullOnDelete();
            }

            if (!Schema::hasColumn('returned_packages', 'tracking_number')) {
                $table->string('tracking_number')->nullable()->unique()->after('station_id');
            }

            if (!Schema::hasColumn('returned_packages', 'linehaul_id')) {
                $table->string('linehaul_id')->nullable()->after('tracking_number');
            }

            if (!Schema::hasColumn('returned_packages', 'courier_phone')) {
                $table->string('courier_phone', 50)->nullable()->after('linehaul_id');
            }

            if (!Schema::hasColumn('returned_packages', 'reason')) {
                $table->string('reason')->nullable()->after('courier_phone');
            }

            if (!Schema::hasColumn('returned_packages', 'note')) {
                $table->text('note')->nullable()->after('reason');
            }

            if (!Schema::hasColumn('returned_packages', 'status')) {
                $table->string('status')->default('Dispatched to Linehaul')->after('note');
            }

            if (!Schema::hasColumn('returned_packages', 'return_date')) {
                $table->dateTime('return_date')->nullable()->after('status');
            }
        });

        // Backfill tracking_number from legacy package_code if both columns exist
        if (
            Schema::hasColumn('returned_packages', 'tracking_number')
            && Schema::hasColumn('returned_packages', 'package_code')
        ) {
            \Illuminate\Support\Facades\DB::table('returned_packages')
                ->whereNull('tracking_number')
                ->whereNotNull('package_code')
                ->update([
                    'tracking_number' => \Illuminate\Support\Facades\DB::raw('`package_code`'),
                ]);
        }

        // Drop legacy columns/foreign keys if present
        if (Schema::hasColumn('returned_packages', 'linehaul_dispatch_id')) {
            Schema::table('returned_packages', function (Blueprint $table) {
                try {
                    $table->dropForeign(['linehaul_dispatch_id']);
                } catch (\Throwable $e) {
                    // Ignore if foreign key does not exist or uses a custom name
                }
                $table->dropColumn('linehaul_dispatch_id');
            });
        }

        if (Schema::hasColumn('returned_packages', 'package_code')) {
            Schema::table('returned_packages', function (Blueprint $table) {
                $table->dropColumn('package_code');
            });
        }

        if (Schema::hasColumn('returned_packages', 'scanned_at')) {
            Schema::table('returned_packages', function (Blueprint $table) {
                $table->dropColumn('scanned_at');
            });
        }

        // Add composite index if station_id and status exist
        if (
            Schema::hasColumn('returned_packages', 'station_id')
            && Schema::hasColumn('returned_packages', 'status')
        ) {
            Schema::table('returned_packages', function (Blueprint $table) {
                try {
                    $table->index(['station_id', 'status'], 'returned_packages_station_id_status_index');
                } catch (\Throwable $e) {
                    // Ignore if index already exists
                }
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('returned_packages')) {
            return;
        }

        Schema::table('returned_packages', function (Blueprint $table) {
            if (!Schema::hasColumn('returned_packages', 'linehaul_dispatch_id')) {
                $table->unsignedBigInteger('linehaul_dispatch_id')->nullable()->after('id');
            }
            if (!Schema::hasColumn('returned_packages', 'package_code')) {
                $table->string('package_code')->nullable()->index()->after('linehaul_dispatch_id');
            }
            if (!Schema::hasColumn('returned_packages', 'scanned_at')) {
                $table->timestamp('scanned_at')->nullable()->after('package_code');
            }
        });

        if (
            Schema::hasColumn('returned_packages', 'package_code')
            && Schema::hasColumn('returned_packages', 'tracking_number')
        ) {
            \Illuminate\Support\Facades\DB::table('returned_packages')
                ->whereNull('package_code')
                ->whereNotNull('tracking_number')
                ->update([
                    'package_code' => \Illuminate\Support\Facades\DB::raw('`tracking_number`'),
                ]);
        }

        Schema::table('returned_packages', function (Blueprint $table) {
            try {
                $table->dropIndex('returned_packages_station_id_status_index');
            } catch (\Throwable $e) {
                // Ignore if index does not exist
            }

            if (Schema::hasColumn('returned_packages', 'station_id')) {
                try {
                    $table->dropForeign(['station_id']);
                } catch (\Throwable $e) {
                    // Ignore if foreign key does not exist
                }
            }

            $columnsToDrop = array_values(array_filter([
                'station_id',
                'tracking_number',
                'linehaul_id',
                'courier_phone',
                'reason',
                'note',
                'status',
                'return_date',
            ], fn (string $col) => Schema::hasColumn('returned_packages', $col)));

            if (!empty($columnsToDrop)) {
                $table->dropColumn($columnsToDrop);
            }
        });
    }
};