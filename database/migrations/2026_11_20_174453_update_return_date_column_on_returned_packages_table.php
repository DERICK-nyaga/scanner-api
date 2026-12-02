<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('returned_packages', function (Blueprint $table) {
            // Change return_date to DATETIME so hours, minutes, and seconds are preserved
            $table->dateTime('return_date')->nullable()->change();

            // Optional: add columns used by storeReturnPackage() if not already present
            if (!Schema::hasColumn('returned_packages', 'linehaul_id')) {
                $table->string('linehaul_id')->nullable()->after('tracking_number');
            }
            if (!Schema::hasColumn('returned_packages', 'courier_phone')) {
                $table->string('courier_phone', 50)->nullable()->after('linehaul_id');
            }
            if (!Schema::hasColumn('returned_packages', 'courier_email')) {
                $table->string('courier_email')->nullable()->after('courier_phone');
            }
            if (!Schema::hasColumn('returned_packages', 'note')) {
                $table->text('note')->nullable()->after('status');
            }
        });
    }

    public function down(): void
    {
        Schema::table('returned_packages', function (Blueprint $table) {
            $table->date('return_date')->nullable()->change();

            $columnsToDrop = array_filter([
                'linehaul_id',
                'courier_phone',
                'courier_email',
                'note',
            ], fn ($col) => Schema::hasColumn('returned_packages', $col));

            if (!empty($columnsToDrop)) {
                $table->dropColumn($columnsToDrop);
            }
        });
    }
};