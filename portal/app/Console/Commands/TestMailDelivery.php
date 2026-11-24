<?php

namespace App\Console\Commands;

use App\Mail\SeedGrantNotice;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Audit finding H8: MAIL_MAILER was "log", so every email the portal sent was
 * written to a file and never delivered.
 *
 * Run this after configuring SMTP to prove mail actually leaves the machine.
 * It sends one email in the same design as every seed grant notice:
 *
 *     php artisan gmu:mail-test coordinator@nimr.or.tz
 */
class TestMailDelivery extends Command
{
    protected $signature   = 'gmu:mail-test {recipient : Address to send the test to}';
    protected $description = 'Send a test email to verify mail delivery.';

    public function handle(): int
    {
        $recipient = $this->argument('recipient');
        $mailer    = config('mail.default');

        if ($mailer === 'log') {
            $this->warn('MAIL_MAILER is "log": the message will be written to storage/logs/laravel.log, not delivered.');
            $this->warn('Set real SMTP credentials in .env before relying on reminders.');
        }

        $mail = new SeedGrantNotice(
            recipientName: 'colleague',
            headline: 'NIMR Grants can send email',
            body: 'This is a test from the NIMR Grants portal. If it reached you, the portal\'s notices and reminders will reach staff, reviewers and approvers too. There is nothing to do.',
            actionUrl: route('dashboard'),
            reference: 'Mail test',
            button: 'Open NIMR Grants',
            style: ['kicker' => 'Test'] + SeedGrantNotice::KINDS['update'],
            facts: [['Sent', now()->format('j M Y H:i') . ' EAT'], ['Mailer', $mailer]],
            why: 'You are receiving this because GMU sent a test email to this address.',
            inPortal: false,
        );

        try {
            Mail::to($recipient)->send($mail);
        } catch (\Throwable $e) {
            $this->error('Delivery failed: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->info("Test email dispatched to {$recipient} via the \"{$mailer}\" mailer.");

        if ($mailer !== 'log') {
            $this->line('Check the inbox — and the spam folder — to confirm it arrived.');
        }

        return self::SUCCESS;
    }
}
