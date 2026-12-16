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

// Concept-note reviewers' 72-hour clocks, every quarter hour: GMU when a review
// has not been opened after a day, the reviewer with a day left, both when time is up.
Schedule::command('gmu:seed-review-clocks')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->appendOutputTo(config('logging.scheduler_output') ?: storage_path('logs/seed-reminders.log'));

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

// Weekly management digest every Monday at 08:00 EAT to coordinators and planning officers.
Schedule::command('gmu:send-weekly-digest')
    ->weeklyOn(1, '08:00')
    ->timezone('Africa/Dar_es_Salaam')
    ->when($external)
    ->appendOutputTo(config('logging.scheduler_output') ?: storage_path('logs/weekly-digest.log'));

// Donor calls every morning at 06:50 EAT: staff hear of a call on its opening date, and
// those not yet interested are reminded 3, 2 and 1 days before GMU's interest deadline.
Schedule::command('gmu:donor-call-notices')
    ->dailyAt('06:50')
    ->timezone('Africa/Dar_es_Salaam')
    ->when($external)
    ->appendOutputTo(config('logging.scheduler_output') ?: storage_path('logs/donor-calls.log'));

// The call finder, every Monday at 05:00 EAT: Claude searches the web and the donors' open-calls
// pages, and each call it finds waits on GMU's calls page to be posted or dismissed. Needs
// ANTHROPIC_API_KEY; each run pays for its searches and tokens.
Schedule::command('gmu:find-calls')
    ->weeklyOn(1, '05:00')
    ->timezone('Africa/Dar_es_Salaam')
    ->when($external)
    ->withoutOverlapping(120)
    ->appendOutputTo(config('logging.scheduler_output') ?: storage_path('logs/call-finder.log'));
