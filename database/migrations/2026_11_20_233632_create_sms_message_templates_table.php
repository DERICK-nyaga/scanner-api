<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('sms_message_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name'); // e.g., "Standard Pickup Reminder", "Final Notice"
            $table->text('body');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::table('sms_campaigns', function (Blueprint $table) {
            $table->foreignId('sms_message_template_id')
                ->nullable()
                ->after('title')
                ->constrained('sms_message_templates')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sms_campaigns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sms_message_template_id');
        });

        Schema::dropIfExists('sms_message_templates');
    }
};