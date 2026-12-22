<?php

namespace App\Console\Commands;

use App\Models\FinderRun;
use App\Services\CallFinder;
use Illuminate\Console\Command;

/**
 * Checks files of found calls that still wait. An upload is normally checked as soon as it arrives;
 * this runs every minute to finish one that was cut short, by a restart for example.
 */
class CheckFoundCalls extends Command
{
    protected $signature = 'gmu:check-found-calls';

    protected $description = 'Check uploaded found calls that are still waiting';

    public function handle(CallFinder $finder): int
    {
        foreach (config('gmu.call_finder') ? FinderRun::free()->oldest('started_at')->get() : [] as $run) {
            $finder->check($run);
            $this->line(sprintf('Upload %d: %s. %d calls, %d kept for GMU, %d left out.', $run->id, $run->status, $run->found, $run->kept, count($run->filtered ?? [])));
        }

        return self::SUCCESS;
    }
}
