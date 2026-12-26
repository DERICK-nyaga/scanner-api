<?php

namespace App\Console\Commands;

use App\Mail\AcceptanceLetterExpiryMail;
use App\Models\DocumentSignature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class SendAcceptanceExpiryReminders extends Command
{
    protected $signature = 'applications:send-expiry-reminders {--days=45}';
    protected $description = 'Notify applicants 45 days before their 1-year acceptance letter expires with a /careers/apply link';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $now = now();
        $threshold = $now->copy()->addDays($days);

        $signatures = DocumentSignature::with('application')
            ->where('document_type', 'acceptance_letter')
            ->where('status', 'valid')
            ->whereNotNull('expires_at')
            ->whereNull('renewal_reminder_sent_at')
            ->where('expires_at', '<=', $threshold)
            ->get();

        $reapplyUrl = route('careers.apply');
        $sentCount = 0;

        foreach ($signatures as $signature) {
            $email = $signature->application?->email;
            if (!$email) {
                continue;
            }

            $daysRemaining = max(0, (int) $now->diffInDays($signature->expires_at, false));

            Mail::to($email)->send(new AcceptanceLetterExpiryMail($signature, $reapplyUrl, $daysRemaining));

            $signature->update(['renewal_reminder_sent_at' => $now]);
            $sentCount++;
        }

        $this->info("Sent {$sentCount} acceptance letter expiry reminder(s).");

        return self::SUCCESS;
    }
}