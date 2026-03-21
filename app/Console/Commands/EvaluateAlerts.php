<?php

namespace App\Console\Commands;

use App\Services\AlertEvaluator;
use Illuminate\Console\Command;

class EvaluateAlerts extends Command
{
    protected $signature = 'alerts:evaluate';

    protected $description = 'Evaluate all alert rules and send notifications';

    public function handle(AlertEvaluator $evaluator): int
    {
        $evaluator->evaluateAll();

        return 0;
    }
}
