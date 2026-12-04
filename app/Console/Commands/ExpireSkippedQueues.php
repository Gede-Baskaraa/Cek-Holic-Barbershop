<?php

namespace App\Console\Commands;

use App\Services\QueueRescueService;
use Illuminate\Console\Command;

class ExpireSkippedQueues extends Command
{
    protected $signature = 'queues:expire-skipped';
    protected $description = 'Hanguskan antrean yang dilewati bila jendela scan ulang sudah lewat';

    public function handle(QueueRescueService $rescue): void
    {
        $count = $rescue->expireStale();
        $this->info("Expired {$count} skipped queue(s).");
    }
}
