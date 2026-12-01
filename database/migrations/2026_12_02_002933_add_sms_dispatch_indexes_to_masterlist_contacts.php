<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('masterlist_contacts', function (Blueprint $table) {
            $table->index(
                ['sms_campaign_id', 'is_archived', 'eligibility_status', 'sms_status'],
                'mc_campaign_arch_elig_status_idx'
            );
            $table->index(
                ['phone', 'sms_status', 'sent_at'],
                'mc_phone_status_sent_idx'
            );
            $table->index(
                ['sms_campaign_id', 'upload_batch_id'],
                'mc_campaign_upload_batch_idx'
            );
            $table->index('provider_message_id', 'mc_provider_msg_id_idx');
        });
    }

    public function down(): void
    {
        Schema::table('masterlist_contacts', function (Blueprint $table) {
            $table->dropIndex('mc_campaign_arch_elig_status_idx');
            $table->dropIndex('mc_phone_status_sent_idx');
            $table->dropIndex('mc_campaign_upload_batch_idx');
            $table->dropIndex('mc_provider_msg_id_idx');
        });
    }
};