<?php

namespace App\Console\Commands;

use App\Mail\LicenseExpiryNotification;
use App\Models\License;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class ProcessLicenseLifecycles extends Command
{
    protected $signature = 'licenses:process-lifecycles';
    protected $description = 'Send 20th Dec expiry reminders and archive expired licenses in Nairobi time';

    public function handle(): int
    {
        $now = Carbon::now('Africa/Nairobi');

        // 1. Archive expired licenses (past Dec 29th or past expires_at)
        License::where('status', '!=', 'archived')
            ->whereDate('expires_at', '<', $now->toDateString())
            ->update(['status' => 'archived']);

        // 2. Every 20th December, notify users whose licenses expire on 29th December
        if ($now->month === 12 && $now->day === 20) {
            $expiringLicenses = License::with(['user', 'station'])
                ->where('status', '!=', 'archived')
                ->whereDate('expires_at', "{$now->year}-12-29")
                ->get();

            foreach ($expiringLicenses as $license) {
                $license->update(['status' => 'expiring_soon']);
                if ($license->user && $license->user->email) {
                    Mail::to($license->user->email)->send(new LicenseExpiryNotification($license));
                }
            }
        }

        return self::SUCCESS;
    }
}