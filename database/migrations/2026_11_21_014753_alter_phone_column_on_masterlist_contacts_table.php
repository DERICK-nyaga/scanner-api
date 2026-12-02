<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('masterlist_contacts', function (Blueprint $table) {
            $table->string('phone', 64)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('masterlist_contacts', function (Blueprint $table) {
            $table->string('phone', 15)->nullable()->change();
        });
    }
};