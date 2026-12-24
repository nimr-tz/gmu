<?php

namespace App\Console\Commands;

use App\Services\DonorFunding\Applying;
use Illuminate\Console\Command;

/** Every morning: who has a donor application step due soon or late, and regular calls opening in two months. */
class DonorDates extends Command
{
    protected $signature = 'gmu:donor-dates';

    protected $description = 'Remind people of their dates on donor applications, and of regular calls about to open';

    public function handle(Applying $applying): int
    {
        $this->info($applying->remind() . ' reminded.');

        return self::SUCCESS;
    }
}
