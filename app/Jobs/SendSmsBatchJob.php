<?php

namespace App\Jobs;

use App\Events\SmsCampaignProgressUpdated;
use App\Models\MasterlistContact;
use App\Models\SmsCampaign;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendSmsBatchJob implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $backoff = 3;

    /**
     * @param int[] $contactIds
     */
    public function __construct(
        public int $campaignId,
        public array $contactIds,
        public string $messageBody,
        public bool $simulate = true
    ) {}

    public function handle(): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $campaign = SmsCampaign::find($this->campaignId);
        if (!$campaign) {
            return;
        }

        $simulate = isset($this->simulate) ? $this->simulate : true;
        $now = now();

        try {
            $contacts = MasterlistContact::whereIn('id', $this->contactIds)
                ->where('sms_campaign_id', $this->campaignId)
                ->where('eligibility_status', 'eligible')
                ->where('sms_status', '!=', 'sent')
                ->orderBy('id')
                ->get();

            $sentIds = [];
            $failedCount = 0;
            $seenPhones = [];
            $lastProcessedContact = null;

            foreach ($contacts as $contact) {
                try {
                    if (blank($contact->phone)) {
                        throw new \RuntimeException('Missing normalized phone number.');
                    }

                    if ($contact->eligibility_status !== 'eligible') {
                        continue;
                    }

                    if (isset($seenPhones[$contact->phone])) {
                        $contact->update([
                            'eligibility_status' => 'duplicate',
                            'exclusion_reason' => 'Duplicate contact number',
                            'sms_status' => 'skipped',
                            'error_message' => null,
                        ]);
                        $lastProcessedContact = $contact;
                        continue;
                    }

                    $seenPhones[$contact->phone] = true;

                    $providerRef = $simulate
                        ? 'SIM-' . strtoupper(uniqid())
                        : 'MSG-' . strtoupper(uniqid());

                    $contact->update([
                        'sms_status' => 'sent',
                        'provider_message_id' => $providerRef,
                        'error_message' => null,
                        'sent_at' => $now,
                    ]);

                    $sentIds[] = $contact->id;
                    $lastProcessedContact = $contact;
                } catch (\Throwable $e) {
                    $contact->update([
                        'sms_status' => 'failed',
                        'error_message' => $e->getMessage(),
                    ]);
                    $failedCount++;
                    $lastProcessedContact = $contact;
                }
            }

            if (!empty($sentIds)) {
                $campaign->increment('total_sent', count($sentIds));
            }

            if ($failedCount > 0) {
                $campaign->increment('total_failed', $failedCount);
            }

            $freshCampaign = $campaign->fresh();
            if ($freshCampaign) {
                event(new SmsCampaignProgressUpdated(
                    campaignId: $freshCampaign->id,
                    totalExtracted: (int) $freshCampaign->total_extracted,
                    totalEligible: (int) $freshCampaign->total_eligible,
                    totalExcluded: (int) $freshCampaign->total_excluded,
                    totalSent: (int) $freshCampaign->total_sent,
                    totalFailed: (int) $freshCampaign->total_failed,
                    status: (string) $freshCampaign->status,
                    contactPhone: $lastProcessedContact?->phone,
                    smsStatus: $lastProcessedContact?->sms_status,
                    errorMessage: $lastProcessedContact?->error_message,
                ));
            }
        } catch (\Throwable $e) {
            Log::error('SendSmsBatchJob failed unexpectedly', [
                'campaign_id' => $this->campaignId,
                'error' => $e->getMessage(),
            ]);

            $remaining = MasterlistContact::whereIn('id', $this->contactIds)
                ->where('sms_campaign_id', $this->campaignId)
                ->where('sms_status', '!=', 'sent')
                ->get();

            if ($remaining->isNotEmpty()) {
                MasterlistContact::whereIn('id', $remaining->pluck('id')->all())->update([
                    'sms_status' => 'failed',
                    'error_message' => $e->getMessage(),
                ]);
                $campaign->increment('total_failed', $remaining->count());
            }

            $freshCampaign = $campaign->fresh();
            if ($freshCampaign) {
                event(new SmsCampaignProgressUpdated(
                    campaignId: $freshCampaign->id,
                    totalExtracted: (int) $freshCampaign->total_extracted,
                    totalEligible: (int) $freshCampaign->total_eligible,
                    totalExcluded: (int) $freshCampaign->total_excluded,
                    totalSent: (int) $freshCampaign->total_sent,
                    totalFailed: (int) $freshCampaign->total_failed,
                    status: (string) $freshCampaign->status,
                    contactPhone: $remaining->first()?->phone,
                    smsStatus: 'failed',
                    errorMessage: $e->getMessage(),
                ));
            }

            throw $e;
        }
    }
}