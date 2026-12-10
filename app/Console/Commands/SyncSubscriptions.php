<?php

namespace App\Console\Commands;

use App\Services\SubscriptionService;
use Illuminate\Console\Command;

class SyncSubscriptions extends Command
{
    protected $signature = 'subscriptions:sync';

    protected $description = 'Remind companies before their subscription ends and expire those past their grace days';

    public function handle(SubscriptionService $subscriptions): int
    {
        $this->info($subscriptions->sync().' subscription reminder(s) sent.');

        return self::SUCCESS;
    }
}
