<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:notify-expiring-accounts')]
#[Description('Command description')]
class NotifyExpiringAccounts extends Command
{
    /**
     * Execute the console command.
     */
    public function handle()
    {
        //
    }
}
