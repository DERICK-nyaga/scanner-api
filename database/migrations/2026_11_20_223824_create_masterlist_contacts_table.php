<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('masterlist_contacts')) {
            return;
        }

        Schema::create('masterlist_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sms_campaign_id')->constrained()->cascadeOnDelete();
            $table->string('raw_phone')->nullable();
            $table->string('phone', 15)->nullable()->index(); // Normalized: 07XXXXXXXX or 01XXXXXXXX
            $table->string('customer_name')->nullable();
            $table->text('notes')->nullable();
            $table->json('raw_row')->nullable(); // Preserves extra fields/characters from PDF/CSV
            $table->string('eligibility_status')->default('eligible'); // eligible, excluded, invalid, duplicate
            $table->string('exclusion_reason')->nullable();
            $table->string('sms_status')->default('pending'); // pending, queued, sent, failed, skipped
            $table->string('provider_message_id')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['sms_campaign_id', 'eligibility_status', 'sms_status'], 'campaign_elig_sms_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('masterlist_contacts');
    }
};