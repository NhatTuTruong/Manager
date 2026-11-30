<?php

namespace App\Console\Commands;

use App\Services\StoreEvaluator;
use Illuminate\Console\Command;

class EvaluateStoresCommand extends Command
{
    protected $signature = 'aff:evaluate-stores';

    protected $description = 'Recalculate evaluation status for every store';

    public function handle(StoreEvaluator $evaluator): int
    {
        // Workspace chung: đánh giá một lần cho toàn bộ Store.
        $count = $evaluator->refreshAll();

        $this->info("Evaluated {$count} stores.");

        return self::SUCCESS;
    }
}
