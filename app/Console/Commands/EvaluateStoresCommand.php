<?php

namespace App\Console\Commands;

use App\Services\StoreEvaluator;
use App\Support\Tenancy;
use Illuminate\Console\Command;

class EvaluateStoresCommand extends Command
{
    protected $signature = 'aff:evaluate-stores';

    protected $description = 'Recalculate evaluation status for every store';

    public function handle(StoreEvaluator $evaluator): int
    {
        $count = 0;

        Tenancy::forEachUser(function () use ($evaluator, &$count): void {
            $count += $evaluator->refreshAll();
        });

        $this->info("Evaluated {$count} stores.");

        return self::SUCCESS;
    }
}
