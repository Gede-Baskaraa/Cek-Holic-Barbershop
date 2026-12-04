<?php

namespace App\Console\Commands;

use App\Models\Queue;
use App\Services\QueueRescueService;
use Illuminate\Console\Command;

class AutoSkipCalledQueues extends Command
{
    protected $signature = 'queues:auto-skip';
    protected $description = 'Auto-skip antrean dipanggil >5 menit (masih bisa diselamatkan customer)';

    public function handle(QueueRescueService $rescue): void
    {
        $count = $rescue->autoSkipCalled();
        $this->info("Auto-skipped {$count} called queue(s).");
    }
}
