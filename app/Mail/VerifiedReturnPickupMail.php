<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class VerifiedReturnPickupMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param array<int, array{tracking_number: string, station_name: string}> $packages
     */
    public function __construct(
        public string $stationSummary,
        public string $agentName,
        public string $agentIdDetails,
        public string $verifiedAt,
        public array $packages
    ) {}

    public function envelope(): Envelope
    {
        $count = count($this->packages);

        return new Envelope(
            subject: "Verified Return Pickup Scan Items - {$this->stationSummary} ({$count})",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.verified-return-pickup',
        );
    }
}