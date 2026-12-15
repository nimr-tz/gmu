<?php

namespace App\Console\Commands;

use App\Services\SeedGrant\Reminders;
use Illuminate\Console\Command;

/**
 * Concept-note reviewers' 72-hour clocks (App\Services\SeedGrant\Reminders::clocks()).
 * Runs every quarter hour, so "time is up" reaches people within minutes.
 */
class CheckSeedReviewClocks extends Command
{
    protected $signature = 'gmu:seed-review-clocks {--dry-run : Count what would be sent without sending}';

    protected $description = 'Tell GMU and concept-note reviewers about unopened reviews, a day left, and time running out.';

    private const LABELS = [
        'review-unopened' => 'not opened after a day (to GMU)',
        'review-left'     => 'a day left (to the reviewer)',
        'review-over'     => 'time is up (to the reviewer)',
        'review-over-gmu' => 'time is up (to GMU)',
    ];

    public function handle(Reminders $reminders): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $counts = $reminders->clocks($dryRun);

        foreach ($counts as $kind => $count) {
            if ($count > 0) {
                $this->line(sprintf('  %d × %s', $count, self::LABELS[$kind]));
            }
        }
        $this->info(($dryRun ? '[dry run] ' : '') . array_sum($counts) . ' review clock notice(s)' . ($dryRun ? ' due.' : ' sent.'));

        return self::SUCCESS;
    }
}
