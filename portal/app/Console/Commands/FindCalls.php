<?php

namespace App\Console\Commands;

use App\Services\CallFinder;
use Illuminate\Console\Command;

/**
 * Once a week, the call finder searches for open funding calls and leaves each one it finds for
 * GMU to check, post or dismiss (plan of 14 Dec 2026). Each run uses the Claude API's web search,
 * which is paid for per search and per token: the run's counts are kept on finder_runs.
 */
class FindCalls extends Command
{
    protected $signature = 'gmu:find-calls';

    protected $description = 'Search the web and the donors\' open-calls pages for funding calls, for GMU to check';

    public function handle(CallFinder $finder): int
    {
        if (! $finder->isReady()) {
            $this->warn('The call finder needs donor funding switched on (GMU_EXTERNAL_GRANTS) and ANTHROPIC_API_KEY set.');

            return self::SUCCESS;
        }

        $run = $finder->run();
        $this->line(sprintf('Call finder run %d: %s. %d searches, %d calls read, %d kept for GMU, %d filtered out.',
            $run->id, $run->status, $run->searches, $run->found, $run->kept, count($run->filtered ?? [])));
        if ($run->error) {
            $this->error($run->error);
        }

        return $run->status === 'done' ? self::SUCCESS : self::FAILURE;
    }
}
