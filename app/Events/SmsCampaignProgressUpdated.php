<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class SmsCampaignProgressUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public int $campaignId,
        public int $totalExtracted,
        public int $totalEligible,
        public int $totalExcluded,
        public int $totalSent,
        public int $totalFailed,
        public string $status,
        public ?string $contactPhone = null,
        public ?string $smsStatus = null,
        public ?string $errorMessage = null,
    ) {}

    public function broadcastOn(): Channel
    {
        return new Channel("sms-campaign.{$this->campaignId}");
    }

    public function broadcastAs(): string
    {
        return 'campaign.progress';
    }

    public function broadcastWith(): array
    {
        return [
            'id' => $this->campaignId,
            'total_extracted' => $this->totalExtracted,
            'total_eligible' => $this->totalEligible,
            'total_excluded' => $this->totalExcluded,
            'total_sent' => $this->totalSent,
            'total_failed' => $this->totalFailed,
            'status' => $this->status,
            'contact_phone' => $this->contactPhone,
            'sms_status' => $this->smsStatus,
            'error_message' => $this->errorMessage,
        ];
    }
}