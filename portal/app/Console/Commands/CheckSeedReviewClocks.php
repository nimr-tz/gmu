<?php

namespace App\Console\Commands;

use App\Services\SeedGrant\Reminders;
use Illuminate\Console\Command;

/**
 * Concept-note reviewers' 48-hour clocks (App\Services\SeedGrant\Reminders::clocks()).
 * Runs every minute, so a note is back with GMU as soon as its reviewer's time runs out.
 */
class CheckSeedReviewClocks extends Command
{
    protected $signature = 'gmu:seed-review-clocks {--dry-run : Count what would be sent without sending}';

    protected $description = 'Take back concept notes whose reviewer ran out of time, and remind reviewers and GMU before that.';

    private const LABELS = [
        'review-released' => 'time ran out, back with GMU',
        'review-left'     => 'a day left (to the reviewer)',
        'review-unopened' => 'not opened after a day (to GMU)',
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
        if (array_sum($counts) === 0 && ! $dryRun) {
            return self::SUCCESS;   // every minute: nothing to say, nothing in the log
        }
        $this->info(($dryRun ? '[dry run] ' : '') . array_sum($counts) . ' review clock notice(s)' . ($dryRun ? ' due.' : ' sent.'));

        return self::SUCCESS;
    }
}
