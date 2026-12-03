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
        Schema::table('stations', function (Blueprint $table): void {
            $table->unsignedSmallInteger('failed_login_attempts')->default(0);
            $table->unsignedTinyInteger('login_cooloff_count')->default(0);
            $table->timestamp('login_cooloff_until')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stations', function (Blueprint $table): void {
            $table->dropColumn([
                'failed_login_attempts',
                'login_cooloff_count',
                'login_cooloff_until',
            ]);
        });
    }
};
