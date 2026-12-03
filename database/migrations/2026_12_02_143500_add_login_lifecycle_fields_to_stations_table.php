<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stations', function (Blueprint $table) {
            $table->boolean('is_active')->default(true);
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamp('access_expires_at')->nullable();
            $table->unsignedSmallInteger('remaining_access_days')->default(0);
            $table->timestamp('expiry_warning_sent_at')->nullable();
            $table->timestamp('expiry_notice_sent_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
        });

        DB::table('stations')->whereNull('access_expires_at')->update([
            'access_expires_at' => now()->addMonthsNoOverflow(2),
        ]);
    }

    public function down(): void
    {
        Schema::table('stations', function (Blueprint $table) {
            $table->dropColumn([
                'is_active',
                'revoked_at',
                'email_verified_at',
                'access_expires_at',
                'remaining_access_days',
                'expiry_warning_sent_at',
                'expiry_notice_sent_at',
                'last_seen_at',
            ]);
        });
    }
};
