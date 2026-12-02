<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('access_invites', function (Blueprint $table) {
            if (!Schema::hasColumn('access_invites', 'user_id')) {
                $table->unsignedBigInteger('user_id')->nullable()->index();
            }
            if (!Schema::hasColumn('access_invites', 'invite_url')) {
                $table->string('invite_url', 500)->nullable();
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'access_invite_id')) {
                $table->unsignedBigInteger('access_invite_id')->nullable()->index();
            }
            if (!Schema::hasColumn('users', 'access_link')) {
                $table->string('access_link', 500)->nullable();
            }
            if (!Schema::hasColumn('users', 'access_expires_at')) {
                $table->timestamp('access_expires_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('access_invites', function (Blueprint $table) {
            $cols = array_filter(['user_id', 'invite_url'], fn ($c) => Schema::hasColumn('access_invites', $c));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('users', function (Blueprint $table) {
            $cols = array_filter(['access_invite_id', 'access_link', 'access_expires_at'], fn ($c) => Schema::hasColumn('users', $c));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};