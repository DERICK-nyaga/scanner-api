<?php

namespace App\Console\Commands;

use App\Models\Station;
use App\Models\User;
use App\Support\NotificationSimulator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('accounts:notify-expiring')]
#[Description('Notify operators of upcoming or elapsed account expiry')]
class NotifyExpiringAccounts extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $now = now();
        $warningCutoff = $now->copy()->addDays(7);

        User::query()
            ->where('is_active', true)
            ->whereNotNull('access_expires_at')
            ->where('access_expires_at', '<=', $warningCutoff)
            ->orderBy('id')
            ->chunkById(100, function ($users) use ($now): void {
                foreach ($users as $user) {
                    if ($user->access_expires_at->greaterThan($now)) {
                        if ($user->expiry_warning_sent_at) {
                            continue;
                        }

                        $days = max(1, (int) ceil($now->diffInSeconds($user->access_expires_at) / 86400));
                        NotificationSimulator::email(
                            $user->email,
                            'Your PickUp Hub account expires soon',
                            "Hello {$user->name},\n\nYour PickUp Hub account expires in {$days} day(s), on {$user->access_expires_at->timezone('Africa/Nairobi')->format('d M Y H:i')} EAT. Contact an administrator to reactivate your account."
                        );
                        $user->forceFill(['expiry_warning_sent_at' => $now])->save();

                        continue;
                    }

                    $user->forceFill([
                        'is_active' => false,
                        'revoked_at' => $now,
                        'remaining_access_days' => 0,
                        'expiry_notice_sent_at' => $now,
                    ])->save();
                    NotificationSimulator::email(
                        $user->email,
                        'Your PickUp Hub account has expired',
                        "Hello {$user->name},\n\nYour PickUp Hub account has expired. You can no longer sign in. Contact an administrator to reactivate your account and receive a new login link."
                    );
                    $this->info("Expired account {$user->id} and sent notice.");
                }
            });

        Station::query()
            ->where('is_active', true)
            ->whereNotNull('access_expires_at')
            ->where('access_expires_at', '<=', $warningCutoff)
            ->orderBy('id')
            ->chunkById(100, function ($stations) use ($now): void {
                foreach ($stations as $station) {
                    if ($station->access_expires_at->greaterThan($now)) {
                        if ($station->expiry_warning_sent_at) {
                            continue;
                        }

                        $days = max(1, (int) ceil($now->diffInSeconds($station->access_expires_at) / 86400));
                        NotificationSimulator::email(
                            $station->email,
                            'Your PickUp Hub station account expires soon',
                            "Hello {$station->name},\n\nYour station account expires in {$days} day(s), on {$station->access_expires_at->timezone('Africa/Nairobi')->format('d M Y H:i')} EAT. Contact an administrator to reactivate access."
                        );
                        $station->forceFill(['expiry_warning_sent_at' => $now])->save();

                        continue;
                    }

                    $station->forceFill([
                        'is_active' => false,
                        'revoked_at' => $now,
                        'remaining_access_days' => 0,
                        'expiry_notice_sent_at' => $now,
                    ])->save();
                    NotificationSimulator::email(
                        $station->email,
                        'Your PickUp Hub station account has expired',
                        "Hello {$station->name},\n\nYour station account has expired. You can no longer sign in. Contact an administrator to reactivate your account and receive a new login link."
                    );
                    $this->info("Expired station account {$station->id} and sent notice.");
                }
            });

        return self::SUCCESS;
    }
}
