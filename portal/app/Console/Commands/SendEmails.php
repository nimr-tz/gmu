<?php

namespace App\Console\Commands;

use App\Services\Email\Outbox;
use Illuminate\Console\Command;

/** Sends the next batch of the email manager's waiting copies. Runs every minute. */
class SendEmails extends Command
{
    protected $signature = 'gmu:send-emails';

    protected $description = 'Send the next batch of emails waiting in the email manager';

    public function handle(Outbox $outbox): int
    {
        if ($sent = $outbox->deliver(max(1, (int) config('gmu.emails_per_minute')))) {
            $this->line("Sent {$sent}.");
        }

        return self::SUCCESS;
    }
}
