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
use Illuminate\Support\Facades\Http;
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
        public ?bool $simulate = null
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

        $simulate = isset($this->simulate)
            ? $this->simulate
            : (bool) config('services.sms_gateway.simulate', true);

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

                    $providerRef = $this->dispatchSms($contact->phone, $this->messageBody, $simulate);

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

            $this->broadcastProgress($campaign->fresh(), $lastProcessedContact);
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

            $this->broadcastProgress($campaign->fresh(), $remaining->first(), 'failed', $e->getMessage());

            throw $e;
        }
    }

    private function dispatchSms(string $phone, string $messageBody, bool $simulate): string
    {
        if ($simulate) {
            return 'SIM-' . strtoupper(uniqid());
        }

        $internationalPhone = preg_match('/^0([17]\d{8})$/', $phone, $m)
            ? '+254' . $m[1]
            : $phone;

        $driver = config('services.sms_gateway.driver', 'log');

        if ($driver === 'africastalking') {
            $username = config('services.sms_gateway.username');
            $apiKey = config('services.sms_gateway.api_key');
            $from = config('services.sms_gateway.sender_id');

            $payload = [
                'username' => $username,
                'to' => $internationalPhone,
                'message' => $messageBody,
            ];
            if (!blank($from)) {
                $payload['from'] = $from;
            }

            $response = Http::asForm()
                ->withHeaders([
                    'apiKey' => (string) $apiKey,
                    'Accept' => 'application/json',
                ])
                ->timeout(15)
                ->post('https://api.africastalking.com/version1/messaging', $payload);

            if (!$response->successful()) {
                throw new \RuntimeException('SMS gateway HTTP error: ' . $response->status());
            }

            $recipient = data_get($response->json(), 'SMSMessageData.Recipients.0');
            $status = strtoupper((string) data_get($recipient, 'status', ''));

            if (!in_array($status, ['SUCCESS', 'SENT', 'QUEUED'], true)) {
                throw new \RuntimeException('SMS gateway rejected message: ' . ($status ?: 'UNKNOWN'));
            }

            return (string) (data_get($recipient, 'messageId') ?: ('AT-' . strtoupper(uniqid())));
        }

        Log::info('Live SMS driver fallback logged message', [
            'phone' => $internationalPhone,
            'driver' => $driver,
        ]);

        return 'LIVE-' . strtoupper(uniqid());
    }

    private function broadcastProgress(
        ?SmsCampaign $campaign,
        ?MasterlistContact $contact = null,
        ?string $overrideStatus = null,
        ?string $overrideError = null
    ): void {
        if (!$campaign) {
            return;
        }

        event(new SmsCampaignProgressUpdated(
            campaignId: $campaign->id,
            totalExtracted: (int) $campaign->total_extracted,
            totalEligible: (int) $campaign->total_eligible,
            totalExcluded: (int) $campaign->total_excluded,
            totalSent: (int) $campaign->total_sent,
            totalFailed: (int) $campaign->total_failed,
            status: (string) $campaign->status,
            contactPhone: $contact?->phone,
            smsStatus: $overrideStatus ?? $contact?->sms_status,
            errorMessage: $overrideError ?? $contact?->error_message,
        ));
    }
}