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
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('operator')->after('password');
            $table->unsignedSmallInteger('remaining_access_days')->default(0)->after('access_expires_at');
            $table->timestamp('expiry_warning_sent_at')->nullable()->after('remaining_access_days');
            $table->timestamp('expiry_notice_sent_at')->nullable()->after('expiry_warning_sent_at');
        });

        Schema::table('access_invites', function (Blueprint $table) {
            $table->string('purpose', 20)->default('activation')->after('invite_url');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('access_invites', function (Blueprint $table) {
            $table->dropColumn('purpose');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'remaining_access_days', 'expiry_warning_sent_at', 'expiry_notice_sent_at']);
        });
    }
};
