<?php

namespace App\Mail;

use App\Models\Station;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class StationDiscrepancyReportMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $stationLabel;

    /**
     * @param  array<int, array<string, mixed>>  $discrepancies
     * @param  array<int, string>  $missingItems
     * @param  array<int, string>  $unexpectedItems
     * @param  array<int, string>  $filteredInvalidScans
     */
    public function __construct(
        public Station $station,
        public array $discrepancies = [],
        public array $missingItems = [],
        public array $unexpectedItems = [],
        public array $filteredInvalidScans = [],
        public string $generatedAt = '',
        public string $customSubject = ''
    ) {
        $this->stationLabel = $station->unique_identifier
            ?: ($station->name ?: "Station #{$station->id}");
    }

    public function envelope(): Envelope
    {
        $subject = trim($this->customSubject) !== ''
            ? $this->customSubject
            : sprintf(
                'Discrepancy Report — %s (%d missing, %d unexpected)',
                $this->stationLabel,
                count($this->missingItems),
                count($this->unexpectedItems)
            );

        return new Envelope(
            subject: $subject,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.station_discrepancy_report',
        );
    }

    /**
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}