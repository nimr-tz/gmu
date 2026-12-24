<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Configuration and data health. Runs before the reminder jobs so a silent
// misconfiguration (mail set to "log", debug left on) is visible in the log
// rather than discovered when a deadline is missed (finding H8).
Schedule::command('gmu:health')
    ->dailyAt('06:30')
    ->timezone('Africa/Dar_es_Salaam')
    ->appendOutputTo(config('logging.scheduler_output') ?: storage_path('logs/health.log'));

// Seed grant reminders every morning at 07:00 EAT: reviews, revision responses,
// concept notes and full proposals due within SeedGrant::REMINDER_DAYS, and
// reviews that are late.
Schedule::command('gmu:seed-reminders')
    ->dailyAt('07:00')
    ->timezone('Africa/Dar_es_Salaam')
    ->appendOutputTo(config('logging.scheduler_output') ?: storage_path('logs/seed-reminders.log'));

// Concept-note reviewers' 48-hour clocks, every minute: a note goes back to GMU when time runs
// out; before that, the reviewer hears with a day left and GMU if it has not been opened.
Schedule::command('gmu:seed-review-clocks')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->appendOutputTo(config('logging.scheduler_output') ?: storage_path('logs/seed-reminders.log'));

// The email manager: the next batch of copies waiting to go, every minute (GMU_EMAILS_PER_MINUTE).
Schedule::command('gmu:send-emails')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->appendOutputTo(config('logging.scheduler_output') ?: storage_path('logs/emails.log'));

// External grants only (GMU_EXTERNAL_GRANTS). While those features are hidden
// these jobs do not run, so nobody is emailed about awards, reports or calls
// they cannot see.
$external = fn () => (bool) config('gmu.external_grants');

// Flag compliance deliverables that slipped past their due date, and tell the
// GMU office. Runs before the reminder job so the two agree (finding M6).
Schedule::command('gmu:mark-overdue')
    ->dailyAt('06:45')
    ->timezone('Africa/Dar_es_Salaam')
    ->when($external)
    ->appendOutputTo(config('logging.scheduler_output') ?: storage_path('logs/compliance-overdue.log'));

// Deadline reminders every morning at 07:00 EAT: 30-, 14- and 7-day windows for
// reports and compliance events, 60 and 30 days for ethics renewals.
Schedule::command('gmu:send-deadline-reminders')
    ->dailyAt('07:00')
    ->timezone('Africa/Dar_es_Salaam')
    ->when($external)
    ->appendOutputTo(config('logging.scheduler_output') ?: storage_path('logs/deadline-reminders.log'));

// Donor applications: a reminder three days before a step is due, and once when it is late; regular
// calls two months before they open.
Schedule::command('gmu:donor-dates')
    ->dailyAt('07:10')
    ->timezone('Africa/Dar_es_Salaam')
    ->when($external)
    ->appendOutputTo(config('logging.scheduler_output') ?: storage_path('logs/donor-dates.log'));

// Weekly management digest every Monday at 08:00 EAT to coordinators and planning officers.
Schedule::command('gmu:send-weekly-digest')
    ->weeklyOn(1, '08:00')
    ->timezone('Africa/Dar_es_Salaam')
    ->when($external)
    ->appendOutputTo(config('logging.scheduler_output') ?: storage_path('logs/weekly-digest.log'));

// Files of found calls (GMU_CALL_FINDER) are checked as they arrive; this finishes one that was cut
// short. Kept last: opening the funders' pages takes minutes, and the jobs above should not wait.
Schedule::command('gmu:check-found-calls')
    ->everyMinute()
    ->when(fn () => config('gmu.call_finder') && \App\Models\FinderRun::free()->exists())
    ->withoutOverlapping(60)
    ->appendOutputTo(config('logging.scheduler_output') ?: storage_path('logs/call-finder.log'));
