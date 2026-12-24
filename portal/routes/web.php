<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\CallsController;
use App\Http\Controllers\DonorsController;
use App\Http\Controllers\ProposalApprovalsController;
use App\Http\Controllers\ProposalDocumentsController;
use App\Http\Controllers\ProposalTeamController;
use App\Http\Controllers\ProposalsController;
use App\Http\Controllers\AwardsController;
use App\Http\Controllers\AwardBudgetsController;
use App\Http\Controllers\AwardAmendmentsController;
use App\Http\Controllers\AwardCloseoutController;
use App\Http\Controllers\ExpendituresController;
use App\Http\Controllers\SubAwardsController;
use App\Http\Controllers\ComplianceCalendarController;
use App\Http\Controllers\MonitoringVisitsController;
use App\Http\Controllers\EthicsRenewalsController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\DocumentsController;
use App\Http\Controllers\DonorPoliciesController;
use App\Http\Controllers\NotificationsController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\ResearcherProfileController;
use App\Http\Controllers\LibraryItemsController;
use App\Http\Controllers\AiController;
use App\Http\Controllers\Admin\UsersController;
use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\EmailContactsController;
use App\Http\Controllers\Admin\EmailsController;
use App\Http\Controllers\DonorFunding;
use App\Http\Controllers\SeedGrant;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('login');
});

// "Stop these emails", from the foot of a message GMU sent. The signed link stands in for a sign-in.
Route::middleware(['signed:relative', 'throttle:30,1'])->group(function () {
    Route::get('/emails/stop/{contact}',  [\App\Http\Controllers\StopEmailsController::class, 'show'])->name('emails.stop');
    Route::post('/emails/stop/{contact}', [\App\Http\Controllers\StopEmailsController::class, 'store'])->name('emails.stop.store');
});

Route::middleware(['auth'])->group(function () {

    Route::get('/dashboard',  [DashboardController::class,  'index'])->name('dashboard');
    Route::get('/my-grants',  [DashboardController::class,  'mine'])->name('my-grants');
    // Someone with several roles takes up another (App\Support\RoleSwitch).
    Route::get('/work-as/{role}', [SettingsController::class, 'workAs'])->name('work-as');
    Route::get('/settings',   [SettingsController::class, 'edit'])->name('settings.edit');
    Route::patch('/settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::get('/notifications', [NotificationsController::class, 'index'])->name('notifications.index');
    Route::patch('/notifications/read-all', [NotificationsController::class, 'markAllRead'])->name('notifications.read-all');
    Route::get('/notifications/{notification}/open', [NotificationsController::class, 'open'])->name('notifications.open');
    Route::patch('/notifications/{notification}/read', [NotificationsController::class, 'markRead'])->name('notifications.read');


    // ── Seed grant ─────────────────────────────────────────────────────────
    Route::prefix('seed-grant')->name('seed.')->group(function () {
        Route::get('overview', [SeedGrant\DashboardController::class, 'overview'])->name('overview');

        // Calls: as many as NIMR runs, each with its own features and settings.
        Route::get('calls',                [SeedGrant\CallController::class, 'index'])->name('calls.index');
        Route::get('calls/new',            [SeedGrant\CallController::class, 'create'])->name('calls.create');
        Route::post('calls',               [SeedGrant\CallController::class, 'store'])->name('calls.store');
        Route::get('calls/{call}',         [SeedGrant\CallController::class, 'show'])->name('calls.show');
        Route::get('calls/{call}/settings',[SeedGrant\CallController::class, 'edit'])->name('calls.edit');
        Route::put('calls/{call}',         [SeedGrant\CallController::class, 'update'])->name('calls.update');
        Route::post('calls/{call}/apply',  [SeedGrant\ApplicationController::class, 'start'])->name('calls.apply');
        Route::post('calls/{call}/late-window',   [SeedGrant\CallController::class, 'reopen'])->name('calls.reopen');
        Route::delete('calls/{call}/late-window', [SeedGrant\CallController::class, 'closeLate'])->name('calls.close-late');
        // The earlier single-call addresses, kept so old links still land somewhere sensible.
        Route::get('call',      [SeedGrant\CallController::class, 'current'])->name('call');
        Route::get('call/edit', [SeedGrant\CallController::class, 'editCurrent'])->name('call.edit');

        // Applicant
        Route::post('apply',          [SeedGrant\ApplicationController::class, 'start'])->name('apply');   // the default call
        Route::get('my-application',  [SeedGrant\ApplicationController::class, 'mine'])->name('mine');
        Route::scopeBindings()->prefix('applications/{application}')->name('applications.')->group(function () {
            Route::get('/',                      [SeedGrant\ApplicationController::class, 'show'])->name('show');
            Route::get('submitted',              [SeedGrant\ApplicationController::class, 'submitted'])->name('submitted');
            Route::get('edit',                   [SeedGrant\ApplicationController::class, 'edit'])->name('edit');
            Route::put('/',                      [SeedGrant\ApplicationController::class, 'update'])->name('update');
            // PUT as well: the editor's Submit button shares the Save form, which spoofs PUT.
            Route::match(['post', 'put'], 'submit', [SeedGrant\ApplicationController::class, 'submit'])->name('submit');
            Route::post('documents',             [SeedGrant\ApplicationController::class, 'storeDocument'])->name('documents.store');
            Route::get('documents/{document}',   [SeedGrant\ApplicationController::class, 'downloadDocument'])->name('documents.download');
            Route::delete('documents/{document}',[SeedGrant\ApplicationController::class, 'destroyDocument'])->name('documents.destroy');
            Route::get('agreement',              [SeedGrant\ApplicationController::class, 'agreement'])->name('agreement');
            Route::post('agreement/accept',      [SeedGrant\ApplicationController::class, 'acceptAgreement'])->name('agreement.accept');
            Route::get('agreement/signed',       [SeedGrant\ApplicationController::class, 'signedAgreement'])->name('agreement.signed');
        });

        // GMU
        Route::get('submissions', [SeedGrant\SubmissionsController::class, 'index'])->name('submissions.index');
        Route::get('submissions/export', [SeedGrant\SubmissionsController::class, 'export'])->name('submissions.export');
        Route::get('screening/{call}',   [SeedGrant\SubmissionsController::class, 'screeningQueue'])->name('screening.queue');
        Route::scopeBindings()->middleware('not-own')->prefix('submissions/{application}')->name('submissions.')->group(function () {
            Route::get('/',                             [SeedGrant\SubmissionsController::class, 'show'])->name('show');
            Route::get('screening',                     [SeedGrant\SubmissionsController::class, 'screening'])->name('screening');
            Route::post('screen',                       [SeedGrant\SubmissionsController::class, 'screen'])->name('screen');
            Route::post('reviewers',                    [SeedGrant\SubmissionsController::class, 'assign'])->name('assign');
            Route::delete('reviewers/{assignment}',     [SeedGrant\SubmissionsController::class, 'unassign'])->name('unassign');
            Route::post('start-review',                 [SeedGrant\SubmissionsController::class, 'startReview'])->name('start-review');
            Route::post('decide',                       [SeedGrant\SubmissionsController::class, 'decide'])->name('decide');
            Route::post('send-to-reviewers',            [SeedGrant\SubmissionsController::class, 'sendToReviewers'])->name('send-to-reviewers');
            Route::post('mentorship',                   [SeedGrant\SubmissionsController::class, 'markDevelopment'])->name('mark-development');
            Route::post('issue-agreement',              [SeedGrant\SubmissionsController::class, 'issueAgreement'])->name('issue-agreement');
            Route::post('signed-agreement',             [SeedGrant\SubmissionsController::class, 'uploadSignedAgreement'])->name('signed-agreement');
        });
        Route::get('ranking',        [SeedGrant\RankingController::class, 'index'])->name('ranking');
        Route::get('ranking/{application}', [SeedGrant\RankingController::class, 'panel'])->whereNumber('application')->middleware('not-own')->name('ranking.panel');
        // The concept note results: GMU releases them; the DRCP and the DG read the list.
        Route::get('calls/{call}/shortlist',  [SeedGrant\ShortlistController::class, 'show'])->name('shortlist');
        Route::post('calls/{call}/shortlist', [SeedGrant\ShortlistController::class, 'store'])->name('shortlist.release');
        Route::post('ranking/send',  [SeedGrant\RankingController::class, 'send'])->name('ranking.send');

        // GMU sign-off, DRCP and the Director General
        Route::get('approvals',                    [SeedGrant\ApprovalsController::class, 'index'])->name('approvals.index');
        Route::get('approvals/{application}',      [SeedGrant\ApprovalsController::class, 'show'])->middleware('not-own')->name('approvals.show');
        Route::post('approvals/{application}',     [SeedGrant\ApprovalsController::class, 'decide'])->middleware('not-own')->name('approvals.decide');

        // Reviewers
        Route::get('reviews',                      [SeedGrant\ReviewsController::class, 'index'])->name('reviews.index');
        Route::get('reviews/agreement',            [SeedGrant\ReviewsController::class, 'agreement'])->name('reviews.agreement');
        Route::post('reviews/agreement',           [SeedGrant\ReviewsController::class, 'agree'])->name('reviews.agree');
        Route::get('reviews/reviewed',             [SeedGrant\ReviewsController::class, 'reviewed'])->name('reviews.done');
        Route::get('reviews/{assignment}',         [SeedGrant\ReviewsController::class, 'show'])->name('reviews.show');
        Route::post('reviews/{assignment}/declare',[SeedGrant\ReviewsController::class, 'declare'])->name('reviews.declare');
        Route::put('reviews/{assignment}',         [SeedGrant\ReviewsController::class, 'save'])->name('reviews.save');
        Route::post('reviews/{assignment}/decline',[SeedGrant\ReviewsController::class, 'decline'])->name('reviews.decline');
    });

    Route::middleware(['role:admin,coordinator'])->prefix('admin')->name('admin.')->group(function () {
        Route::resource('users', UsersController::class);
        Route::get('activity-log',       [ActivityLogController::class, 'index'])->name('activity-log.index');
        Route::get('activity-log/{log}', [ActivityLogController::class, 'show'])->name('activity-log.show');

        // The email manager: the address book (people), and the messages sent to it.
        Route::prefix('emails')->name('emails.')->group(function () {
            Route::controller(EmailContactsController::class)->group(function () {
                Route::get('people',            'index')->name('people');
                Route::get('people/add',        'create')->name('people.create');
                Route::post('people/read',      'read')->name('people.read');
                Route::post('people',           'store')->name('people.store');
                Route::patch('people/{contact}', 'update')->whereNumber('contact')->name('people.update');
                Route::post('people/act',       'act')->name('people.act');
                Route::patch('lists/{list}',    'renameList')->name('lists.update');
                Route::delete('lists/{list}',   'destroyList')->name('lists.destroy');
            });
            Route::controller(EmailsController::class)->group(function () {
                Route::get('/',                 'index')->name('index');
                Route::get('new',               'create')->name('create');
                Route::post('preview',          'preview')->name('preview');
                Route::post('/',                'store')->name('store');
                Route::get('{email}',           'show')->whereNumber('email')->name('show');
                Route::put('{email}',           'update')->whereNumber('email')->name('update');
                Route::delete('{email}',        'destroy')->whereNumber('email')->name('destroy');
                Route::post('{email}/retry',    'retry')->name('retry');
                Route::post('{email}/stop',     'stop')->name('stop');
                Route::post('{email}/again',    'again')->name('again');
            });
        });
    });

    // The call finder (GMU_CALL_FINDER), on its own switch: GMU checks what it found on the
    // dashboard. Who may use it is FundingCallPolicy::create.
    Route::middleware('feature:call_finder')->prefix('found-calls')->name('found-calls.')->controller(\App\Http\Controllers\FoundCallsController::class)->group(function () {
        Route::post('upload',              'upload')->name('upload');
        Route::get('{foundCall}',          'show')->whereNumber('foundCall')->name('show');
        Route::post('{foundCall}',         'post')->whereNumber('foundCall')->name('post');
        Route::post('{foundCall}/check',   'check')->whereNumber('foundCall')->name('check');
        Route::post('{foundCall}/dismiss', 'dismiss')->whereNumber('foundCall')->name('dismiss');
    });

    // External grants modules. Hidden unless GMU_EXTERNAL_GRANTS=true (config/gmu.php);
    // switched off they answer 404 rather than being deleted.
    Route::middleware('feature:external_grants')->group(function () {
        Route::get('/analytics',  [AnalyticsController::class,  'index'])->name('analytics')
            ->middleware('role:coordinator,planning_officer,finance_officer');

        // Applying for donor funding (the owner, 24 Dec 2026): App\Services\DonorFunding\Applying owns every step.
        Route::prefix('donor')->name('donor.')->group(function () {
            Route::controller(DonorFunding\ApplyController::class)->group(function () {
                Route::get('tell-gmu', 'tell')->name('tell');
                Route::post('tell-gmu', 'storeTell')->name('tell.store');
                Route::get('calls/{call}/apply', 'create')->name('apply');
                Route::post('calls/{call}/apply', 'store')->name('apply.store');
                Route::get('teams', 'teams')->name('teams');
                Route::post('teams/{need}', 'offer')->name('teams.offer');
                Route::get('regular-calls', 'regular')->name('regular');
                Route::post('regular-calls', 'storeRegularCall')->name('regular.store');
                Route::delete('regular-calls/{regular}', 'destroyRegularCall')->name('regular.destroy');
                Route::post('regular-calls/{regular}/watch', 'watch')->name('regular.watch');
                Route::get('regular-calls/{regular}/apply', 'createRegular')->name('regular.apply');
                Route::post('regular-calls/{regular}/apply', 'storeRegular')->name('regular.apply.store');
            });
            Route::controller(DonorFunding\ApplicationsController::class)->prefix('applications/{application}')->name('applications.')->group(function () {
                Route::get('/', 'show')->name('show');
                Route::get('time', 'time')->name('time');
                Route::post('ask', 'ask')->name('ask');
                Route::post('ask/answer', 'answerAsk')->name('ask.answer');
                Route::post('need', 'need')->name('need');
                Route::post('people/{person}', 'pick')->name('pick');
                Route::post('draft', 'draft')->name('draft');
                Route::post('hand-over', 'handOver')->name('hand-over');
                Route::post('hand-over/answer', 'answerHandOver')->name('hand-over.answer');
                Route::patch('details', 'details')->name('details');
                Route::post('files', 'upload')->name('files.store');
                Route::get('files/{file}', 'download')->name('files.show');
                Route::get('everything', 'everything')->name('everything');
                Route::post('send', 'send')->name('send');
                Route::post('answers', 'answers')->name('answers');
                Route::post('applied', 'applied')->name('applied');
            });
            Route::controller(DonorFunding\OfficeController::class)->group(function () {
                Route::get('told-us', 'tips')->name('tips.index');
                Route::post('told-us/{tip}', 'answerTip')->name('tips.answer');
                Route::get('calls/{call}/who-is-applying', 'call')->name('calls.applying');
                Route::post('calls/{call}/invite', 'invite')->name('calls.invite');
                Route::post('calls/{call}/to-drcp', 'toDrcp')->name('calls.to-drcp');
                Route::post('calls/{call}/lead', 'settle')->name('calls.settle');
                Route::get('proposals', 'index')->name('proposals.index');
                Route::prefix('proposals/{application}')->name('proposals.')->group(function () {
                    Route::get('/', 'show')->name('show');
                    Route::post('reviewers', 'reviewers')->name('reviewers');
                    Route::post('reviewers/{review}/replace', 'replace')->name('replace');
                    Route::post('reviewers/{review}/remind', 'remind')->name('remind');
                    Route::post('comments', 'comments')->name('comments');
                    Route::post('back', 'back')->name('back');
                    Route::post('up', 'up')->name('up');
                    Route::post('letter', 'letter')->name('letter');
                    Route::post('hand-out', 'handOut')->name('hand-out');
                    Route::post('part', 'part')->name('part');
                    Route::post('lead-checked', 'leadChecked')->name('lead-checked');
                    Route::post('suggest', 'suggest')->name('suggest');
                });
            });
            Route::controller(DonorFunding\ReviewsController::class)->prefix('reviews')->name('reviews.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('{review}', 'show')->name('show');
                Route::post('{review}', 'save')->name('save');
                Route::post('{review}/cannot', 'cannot')->name('cannot');
            });
            Route::controller(DonorFunding\ApprovalsController::class)->prefix('approvals')->name('approvals.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'approve')->name('approve');
                Route::post('calls/{call}/lead', 'settle')->name('settle');
            });
        });

        Route::resource('calls', CallsController::class);
        Route::get('calls/{call}/document',       [CallsController::class, 'downloadDocument'])->name('calls.document');
        Route::post('calls/{call}/interest',     [CallsController::class, 'expressInterest'])->name('calls.interest');
        Route::post('calls/{call}/select-team',  [CallsController::class, 'selectTeam'])->name('calls.select-team');
        Route::resource('proposals', ProposalsController::class);
        Route::post('proposals/{proposal}/review', [ProposalsController::class, 'submitReview'])->name('proposals.review');
        Route::post('proposals/{proposal}/approval', [ProposalApprovalsController::class, 'store'])->name('proposals.approval');

        // Proposal artefacts and team — the pre-award records that had models and
        // tables but no way to create them (finding M7).
        Route::scopeBindings()->group(function () {
            Route::post('proposals/{proposal}/documents',                [ProposalDocumentsController::class, 'store'])->name('proposals.documents.store');
            Route::get('proposals/{proposal}/documents/{document}',      [ProposalDocumentsController::class, 'download'])->name('proposals.documents.download');
            Route::delete('proposals/{proposal}/documents/{document}',   [ProposalDocumentsController::class, 'destroy'])->name('proposals.documents.destroy');

            Route::post('proposals/{proposal}/team',                     [ProposalTeamController::class, 'store'])->name('proposals.team.store');
            Route::delete('proposals/{proposal}/team/{member}',          [ProposalTeamController::class, 'destroy'])->name('proposals.team.destroy');
        });
        Route::resource('awards', AwardsController::class);
        Route::get('awards/{award}/contract',     [AwardsController::class, 'downloadContract'])->name('awards.contract');

        // Closeout & lessons learned — GM-BPF workflow D
        Route::get('awards/{award}/closeout',          [AwardCloseoutController::class, 'show'])->name('awards.closeout');
        Route::patch('awards/{award}/closeout',        [AwardCloseoutController::class, 'update'])->name('awards.closeout.update');
        Route::post('awards/{award}/closeout/complete',[AwardCloseoutController::class, 'complete'])->name('awards.closeout.complete');

        // Award sub-resources. scopeBindings() makes Laravel resolve each child
        // through its parent award, so a budget line belonging to another award
        // cannot be reached through this one (finding H5).
        Route::scopeBindings()->group(function () {
            Route::post('awards/{award}/budgets',              [AwardBudgetsController::class, 'store'])->name('awards.budgets.store');
            Route::delete('awards/{award}/budgets/{budget}',   [AwardBudgetsController::class, 'destroy'])->name('awards.budgets.destroy');

            Route::post('awards/{award}/compliance',           [ComplianceCalendarController::class, 'store'])->name('awards.compliance.store');
            Route::patch('awards/{award}/compliance/{item}',   [ComplianceCalendarController::class, 'update'])->name('awards.compliance.update');
            Route::delete('awards/{award}/compliance/{item}',  [ComplianceCalendarController::class, 'destroy'])->name('awards.compliance.destroy');

            Route::post('awards/{award}/monitoring',           [MonitoringVisitsController::class, 'store'])->name('awards.monitoring.store');
            Route::get('awards/{award}/monitoring/{visit}/report', [MonitoringVisitsController::class, 'downloadReport'])->name('awards.monitoring.report');
            Route::delete('awards/{award}/monitoring/{visit}', [MonitoringVisitsController::class, 'destroy'])->name('awards.monitoring.destroy');

            Route::post('awards/{award}/ethics',               [EthicsRenewalsController::class, 'store'])->name('awards.ethics.store');
            Route::patch('awards/{award}/ethics/{renewal}',    [EthicsRenewalsController::class, 'update'])->name('awards.ethics.update');
            Route::get('awards/{award}/ethics/{renewal}/certificate', [EthicsRenewalsController::class, 'downloadCertificate'])->name('awards.ethics.certificate');

            // Sub-awards to partner institutions
            Route::post('awards/{award}/sub-awards',                        [SubAwardsController::class, 'store'])->name('awards.sub-awards.store');
            Route::patch('awards/{award}/sub-awards/{subAward}',            [SubAwardsController::class, 'update'])->name('awards.sub-awards.update');
            Route::get('awards/{award}/sub-awards/{subAward}/agreement',    [SubAwardsController::class, 'downloadAgreement'])->name('awards.sub-awards.agreement');
            Route::delete('awards/{award}/sub-awards/{subAward}',           [SubAwardsController::class, 'destroy'])->name('awards.sub-awards.destroy');

            // Amendments and no-cost extensions
            Route::post('awards/{award}/amendments',                       [AwardAmendmentsController::class, 'store'])->name('awards.amendments.store');
            Route::patch('awards/{award}/amendments/{amendment}',          [AwardAmendmentsController::class, 'update'])->name('awards.amendments.update');
            Route::get('awards/{award}/amendments/{amendment}/approval',   [AwardAmendmentsController::class, 'downloadApproval'])->name('awards.amendments.approval');
            Route::delete('awards/{award}/amendments/{amendment}',         [AwardAmendmentsController::class, 'destroy'])->name('awards.amendments.destroy');

            // Expenditure ledger
            Route::post('awards/{award}/expenditures',                      [ExpendituresController::class, 'store'])->name('awards.expenditures.store');
            Route::delete('awards/{award}/expenditures/{expenditure}',      [ExpendituresController::class, 'destroy'])->name('awards.expenditures.destroy');
            Route::delete('awards/{award}/ethics/{renewal}',   [EthicsRenewalsController::class, 'destroy'])->name('awards.ethics.destroy');
        });

        Route::resource('reports', ReportsController::class);
        Route::get('reports/{report}/file',       [ReportsController::class, 'download'])->name('reports.download');
        Route::resource('documents', DocumentsController::class);
        Route::resource('donor-policies', DonorPoliciesController::class);
        Route::middleware(['role:coordinator,planning_officer'])->group(function () {
            Route::resource('donors', DonorsController::class);
        });

        // AI Intelligence. Finding M14: these endpoints call a paid API, so they
        // are rate limited per user as well as role-gated.
        Route::middleware(['role:coordinator,planning_officer,finance_officer', 'throttle:20,1'])->group(function () {
            Route::get('ai',                        [AiController::class, 'hub'])->name('ai.hub');
            Route::get('ai/matching',               [AiController::class, 'matchingIndex'])->name('ai.matching');
            Route::get('ai/matching/{call}',        [AiController::class, 'matchCall'])->name('ai.match-call');
            Route::get('ai/risk',                   [AiController::class, 'riskIndex'])->name('ai.risk');
            Route::get('ai/risk/{award}',           [AiController::class, 'riskAnalysis'])->name('ai.risk-analysis');
        });
        Route::middleware('throttle:20,1')->group(function () {
            Route::post('ai/report-quality/{report}', [AiController::class, 'reportQuality'])->name('ai.report-quality');
            Route::post('ai/draft-section',           [AiController::class, 'draftSection'])->name('ai.draft-section');
        });

        // Proposal Library
        Route::resource('library', LibraryItemsController::class);
        Route::post('library/{library}/approve', [LibraryItemsController::class, 'toggleApproval'])->name('library.approve');
        Route::get('library/{library}/copy',     [LibraryItemsController::class, 'copy'])->name('library.copy');

        // Researcher profiles & FCOI
        Route::get('researchers',               [ResearcherProfileController::class, 'index'])->name('researchers.index');
        Route::get('researchers/{user}',        [ResearcherProfileController::class, 'show'])->name('researchers.show');
        Route::get('researchers/{user}/edit',   [ResearcherProfileController::class, 'edit'])->name('researchers.edit');
        Route::put('researchers/{user}',        [ResearcherProfileController::class, 'update'])->name('researchers.update');
        Route::post('researchers/{user}/fcoi',  [ResearcherProfileController::class, 'storeFcoi'])->name('researchers.fcoi.store');
        Route::patch('fcoi/{disclosure}/review',[ResearcherProfileController::class, 'reviewFcoi'])->name('fcoi.review');

    });

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
});

require __DIR__.'/auth.php';
