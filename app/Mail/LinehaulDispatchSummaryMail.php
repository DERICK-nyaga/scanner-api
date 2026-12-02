<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use App\Models\LinehaulDispatch;

class LinehaulDispatchSummaryMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public LinehaulDispatch $dispatch;
    public array $packages;

    /**
     * Create a new message instance.
     */
    public function __construct(LinehaulDispatch $dispatch, array $packages)
    {
        $this->dispatch = $dispatch;
        $this->packages = $packages;
    }

    /**
     * Build the message.
     */
    public function build()
    {
        return $this->subject('Linehaul Package Handover Receipt - ' . $this->dispatch->dispatch_reference)
                    ->view('emails.linehaul_dispatch');
    }
}