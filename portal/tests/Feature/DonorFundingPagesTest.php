<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Models\Document;
use App\Models\Donor;
use App\Models\DonorPolicy;
use App\Models\FundingCall;
use App\Models\LibraryItem;
use App\Models\Proposal;
use App\Models\Report;
use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Every donor funding (external grants) page renders, for each role that uses it,
 * on the external demo portfolio: the owner's "external grant pages" design, rebuilt
 * on layouts.app. A page that throws for one role or one record fails here.
 */
class DonorFundingPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['gmu.external_grants' => true]);
        $this->seed(DemoDataSeeder::class);
        // The seeded administrator must change the generated password first; not what these tests look at.
        User::query()->update(['must_change_password' => false]);
    }

    private function as(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    private function coordinator(): User
    {
        return User::whereHas('role', fn ($q) => $q->where('name', 'coordinator'))->firstOrFail();
    }

    /** Each role and the pages it opens, with the record pages it can reach. */
    public function test_funding_calls_render_for_gmu_and_staff(): void
    {
        $gmu = $this->coordinator();
        $staff = $this->as('f.mchome@nimr.or.tz');

        foreach ([$gmu, $staff] as $user) {
            $this->actingAs($user)->get(route('calls.index'))->assertOk()->assertSee('Funding calls');
            foreach (['open', 'closing_soon', 'past'] as $filter) {
                $this->actingAs($user)->get(route('calls.index', ['filter' => $filter]))->assertOk();
            }
            foreach (FundingCall::where('status', '!=', 'draft')->get() as $call) {
                // A call held until its opening date is GMU's only until then.
                // So is a call whose PI was named to GMU, unless you are on its team.
                if ($user === $staff && (($call->status === 'open' && ! $call->isLive()) || ($call->isNamed() && ! \App\Policies\FundingCallPolicy::onItsTeams($staff, $call)))) {
                    $this->actingAs($user)->get(route('calls.show', $call))->assertForbidden();
                    continue;
                }
                $this->actingAs($user)->get(route('calls.show', $call))->assertOk()->assertSee($call->reference());
            }
        }

        $this->actingAs($gmu)->get(route('calls.create'))->assertOk()->assertSee('Post a funding call');
        $this->actingAs($gmu)->get(route('calls.index'))->assertSee('Shared by staff');
        $this->actingAs($gmu)->get(route('calls.create', ['shared' => \App\Models\SharedCall::value('id')]))->assertOk()->assertSee('Shared by');
        $this->actingAs($staff)->get(route('shared-calls.create'))->assertOk()->assertSee('Share a call you found');
        $this->actingAs($gmu)->get(route('calls.edit', FundingCall::first()))->assertOk()->assertSee('Save funding call');
        $this->actingAs($gmu)->get(route('calls.index', ['search' => 'no such call']))->assertOk()->assertSee('No calls match');
    }

    public function test_proposals_render_for_every_role_that_reads_them(): void
    {
        $people = [
            $this->coordinator(),
            $this->as('f.mchome@nimr.or.tz'),
            $this->as('drcp@nimr.or.tz'),
            $this->as('dg@nimr.or.tz'),
            $this->as('scientist@nimr.or.tz'),
            $this->as('finance@nimr.or.tz'),
        ];

        foreach ($people as $user) {
            $this->actingAs($user)->get(route('proposals.index'))->assertOk();
            foreach (['development', 'review', 'clearance', 'donor', 'decided'] as $stage) {
                $this->actingAs($user)->get(route('proposals.index', ['stage' => $stage]))->assertOk();
            }
            foreach (Proposal::all() as $proposal) {
                if ($user->can('view', $proposal)) {
                    // A named reviewer is taken to their own review page.
                    $this->actingAs($user)->followingRedirects()->get(route('proposals.show', $proposal))->assertOk()->assertSee($proposal->reference());
                }
            }
        }

        // The reviewers' own list (the owner, 16 Dec 2026).
        foreach (['scientist@nimr.or.tz', 'finance@nimr.or.tz'] as $email) {
            $this->actingAs($this->as($email))->get(route('proposal-reviews.index'))->assertOk()->assertSee('Reviews for you');
        }

        $gmu = $this->coordinator();
        $this->actingAs($gmu)->get(route('proposals.create'))->assertOk()->assertSee('Register a proposal');
        foreach (Proposal::all() as $proposal) {
            // The Director General approved it: the details are final (the owner, 16 Dec 2026).
            $proposal->isFrozen()
                ? $this->actingAs($gmu)->get(route('proposals.edit', $proposal))->assertForbidden()
                : $this->actingAs($gmu)->get(route('proposals.edit', $proposal))->assertOk()->assertSee('Save proposal');
        }

        // The DRCP and the DG see the calls, with the proposals sent up under them.
        foreach (['drcp@nimr.or.tz', 'dg@nimr.or.tz'] as $email) {
            $this->actingAs($this->as($email))->get(route('proposal-approvals.index'))->assertOk()->assertSee('Viral load monitoring by SMS');
        }
    }

    public function test_awards_render_for_every_role_that_reads_them(): void
    {
        $people = [
            $this->coordinator(),
            $this->as('f.mchome@nimr.or.tz'),
            $this->as('finance@nimr.or.tz'),
            $this->as('planning@nimr.or.tz'),
            $this->as('drcp@nimr.or.tz'),
        ];

        foreach ($people as $user) {
            $this->actingAs($user)->get(route('awards.index'))->assertOk();
            foreach (['ontrack', 'atrisk', 'offtrack', 'closeout'] as $health) {
                $this->actingAs($user)->get(route('awards.index', ['health' => $health]))->assertOk();
            }
            foreach (Award::all() as $award) {
                if ($user->can('view', $award)) {
                    $this->actingAs($user)->get(route('awards.show', $award))->assertOk()->assertSee($award->reference());
                    $this->actingAs($user)->get(route('awards.closeout', $award))->assertOk()->assertSee('Closeout checklist');
                }
            }
        }

        $gmu = $this->coordinator();
        $this->actingAs($gmu)->get(route('awards.index'))->assertSee('Active awards')->assertSee('Record an award');
        $this->actingAs($gmu)->get(route('awards.create'))->assertOk()->assertSee('Record award');
        foreach (Award::all() as $award) {
            $this->actingAs($gmu)->get(route('awards.edit', $award))->assertOk()->assertSee('Save award');
        }
        $this->actingAs($gmu)->get(route('awards.index', ['search' => 'no such award']))->assertOk()->assertSee('No awards match');
    }

    public function test_a_failed_add_reopens_its_panel_on_the_award(): void
    {
        $award = Award::firstOrFail();

        $this->actingAs($this->coordinator())
            ->from(route('awards.show', $award))
            ->post(route('awards.monitoring.store', $award), ['_form' => 'visit', 'visit_date' => now()->toDateString(), 'findings' => 'Too short'])
            ->assertRedirect(route('awards.show', $award))
            ->assertSessionHasErrors('findings');

        $this->actingAs($this->coordinator())->get(route('awards.show', $award))
            ->assertOk()->assertSee('{ adding: true }', false);
    }

    public function test_reports_render_for_every_role_that_reads_them(): void
    {
        $people = [
            $this->coordinator(),
            $this->as('f.mchome@nimr.or.tz'),
            $this->as('finance@nimr.or.tz'),
            $this->as('planning@nimr.or.tz'),
        ];

        foreach ($people as $user) {
            $this->actingAs($user)->get(route('reports.index'))->assertOk();
            foreach (['overdue', 'due', 'gmu', 'sent'] as $view) {
                $this->actingAs($user)->get(route('reports.index', ['view' => $view]))->assertOk();
            }
            foreach (Report::all() as $report) {
                if ($user->can('view', $report)) {
                    $this->actingAs($user)->get(route('reports.show', $report))->assertOk()->assertSee($report->reference());
                }
                if ($user->can('update', $report)) {
                    $this->actingAs($user)->get(route('reports.edit', $report))->assertOk()->assertSee('Save report');
                }
            }
            $this->actingAs($user)->get(route('reports.create'))->assertOk()->assertSee('Record a report');
        }

        $this->actingAs($this->coordinator())->get(route('reports.index', ['search' => 'no such report']))->assertOk()->assertSee('No reports match');
    }

    public function test_the_lead_pi_sends_a_draft_to_gmu_from_the_report_page(): void
    {
        $pi = $this->as('f.mchome@nimr.or.tz');
        $report = Report::where('status', 'pending')->whereHas('award.proposal', fn ($q) => $q->where('lead_pi_id', $pi->id))->firstOrFail();
        $report->update(['file_path' => 'reports/draft.docx', 'due_date' => now()->addDays(20)]);

        $this->actingAs($pi)->get(route('reports.show', $report))->assertOk()->assertSee('Send to GMU for review');

        $this->actingAs($pi)->put(route('reports.update', $report), [
            'report_type' => $report->report_type, 'title' => $report->title,
            'due_date' => $report->due_date->toDateString(), 'status' => 'submitted',
        ])->assertRedirect(route('reports.show', $report));

        $this->assertSame('submitted', $report->fresh()->status);
        $this->actingAs($pi)->get(route('reports.show', $report))->assertSee('With GMU review');
    }

    public function test_resources_render_for_gmu_and_staff(): void
    {
        $gmu = $this->coordinator();
        $staff = $this->as('f.mchome@nimr.or.tz');

        foreach ([$gmu, $staff] as $user) {
            $this->actingAs($user)->get(route('documents.index'))->assertOk()->assertSee('Document repository');
            foreach (array_keys(\App\Support\DonorLook::DOCUMENT_CATEGORIES) as $category) {
                $this->actingAs($user)->get(route('documents.index', ['category' => $category]))->assertOk();
            }
            $this->actingAs($user)->get(route('documents.create'))->assertOk()->assertSee('Upload document');

            $this->actingAs($user)->get(route('donor-policies.index'))->assertOk()->assertSee('Donor policies and guidelines');
            foreach (array_keys(\App\Support\DonorLook::POLICY_GROUPS) as $group) {
                $this->actingAs($user)->get(route('donor-policies.index', ['group' => $group]))->assertOk();
            }
        }

        foreach (Donor::all() as $donor) {
            $this->actingAs($gmu)->get(route('donors.show', $donor))->assertOk()->assertSee(e($donor->name), false);
        }

        $this->actingAs($gmu)->get(route('donors.index'))->assertOk()->assertSee('Donors and funders');
        foreach (array_keys(\App\Support\DonorLook::DONOR_GROUPS) as $group) {
            $this->actingAs($gmu)->get(route('donors.index', ['group' => $group]))->assertOk();
        }
        $this->actingAs($gmu)->get(route('donors.create'))->assertOk()->assertSee('Add donor');
        $this->actingAs($gmu)->get(route('donors.edit', Donor::first()))->assertOk()->assertSee('Save donor');
        $this->actingAs($gmu)->get(route('donor-policies.create'))->assertOk()->assertSee('Upload guidance');
        foreach (DonorPolicy::all() as $policy) {
            $this->actingAs($gmu)->get(route('donor-policies.edit', $policy))->assertOk()->assertSee('Save guidance');
        }
        foreach (Document::all() as $document) {
            $this->actingAs($gmu)->get(route('documents.edit', $document))->assertOk()->assertSee('Save document');
        }
        $this->actingAs($gmu)->get(route('calls.create', ['donor_id' => Donor::first()->id]))->assertOk();
    }

    public function test_library_and_researcher_profiles_render(): void
    {
        $gmu = $this->coordinator();
        $staff = $this->as('f.mchome@nimr.or.tz');

        foreach ([$gmu, $staff] as $user) {
            $this->actingAs($user)->get(route('library.index'))->assertOk()->assertSee('Proposal library');
            foreach (LibraryItem::all() as $item) {
                if ($user->can('view', $item)) {
                    $this->actingAs($user)->get(route('library.show', $item))->assertOk()->assertSee('Copy text');
                }
            }
            $this->actingAs($user)->get(route('library.create'))->assertOk()->assertSee('Add block');
        }
        foreach (LibraryItem::all() as $item) {
            $this->actingAs($gmu)->get(route('library.edit', $item))->assertOk()->assertSee('Save block');
        }

        $this->actingAs($gmu)->get(route('researchers.index'))->assertOk()->assertSee('Researcher profiles');
        foreach (['yes', 'no'] as $led) {
            $this->actingAs($gmu)->get(route('researchers.index', ['led' => $led]))->assertOk();
        }
        $this->actingAs($gmu)->get(route('researchers.index', ['centre' => 'Mwanza Centre', 'search' => 'malaria']))->assertOk();
        $this->actingAs($gmu)->get(route('researchers.show', $staff))->assertOk()->assertSee($staff->name);
        $this->actingAs($staff)->get(route('researchers.index'))->assertRedirect(route('researchers.show', $staff));
        $this->actingAs($staff)->get(route('researchers.show', $staff))->assertOk()->assertSee('Make a declaration');
        $this->actingAs($staff)->get(route('researchers.edit', $staff))->assertOk()->assertSee('Save profile');

        $this->actingAs($staff)->put(route('researchers.update', $staff), [
            'position' => 'Research Scientist I', 'research_center' => 'Amani Centre', 'expertise_areas' => 'Malaria, vectors',
            'qual_degree' => ['PhD'], 'qual_field' => ['Entomology'], 'qual_institution' => ['LSHTM'], 'qual_year' => ['2019'],
            'pub_title' => ['Insecticide resistance in Kigoma'], 'pub_journal' => ['Malaria Journal'], 'pub_year' => ['2025'], 'pub_doi' => ['10.1/x'],
        ])->assertRedirect(route('researchers.show', $staff));
        $this->actingAs($staff)->get(route('researchers.show', $staff))->assertSee('Insecticide resistance in Kigoma')->assertSee('PhD, Entomology');
    }

    public function test_analytics_render_for_gmu_and_stay_closed_to_staff(): void
    {
        $this->actingAs($this->coordinator())->get(route('analytics'))->assertOk()
            ->assertSee('Portfolio analytics')->assertSee('Proposals by stage')
            ->assertSee('Budget spent against time used')->assertSee(Award::where('status', 'active')->first()->reference());

        $this->actingAs(User::factory()->role('pi')->create())->get(route('analytics'))->assertForbidden();
    }

    public function test_ai_tools_render_and_rank_for_gmu(): void
    {
        $gmu = $this->coordinator();
        $call = FundingCall::where('status', 'open')->first();
        $award = Award::where('status', 'active')->first();

        $this->actingAs($gmu)->get(route('ai.hub'))->assertOk()->assertSee('AI tools')->assertSee('Suggestions only.');
        $this->actingAs($gmu)->get(route('ai.matching'))->assertOk()->assertSee('Pick an open call')->assertSee($call->title);
        $this->actingAs($gmu)->get(route('ai.match-call', $call))->assertOk()->assertSee('Select team on the call')->assertSee('Fit');
        $this->actingAs($gmu)->get(route('ai.risk'))->assertOk()->assertSee('Pick an active award');
        $this->actingAs($gmu)->get(route('ai.risk-analysis', $award))->assertOk()->assertSee('Overall risk')->assertSee($award->reference());

        $report = Report::first();
        $this->actingAs($gmu)->get(route('reports.show', $report))->assertSee('Narrative check');
        $this->actingAs($gmu)->postJson(route('ai.report-quality', $report), ['text' => str_repeat('Objectives were met in full this period. ', 3)])
            ->assertOk()->assertJsonStructure(['rule_issues']);

        $this->actingAs(User::factory()->role('pi')->create())->get(route('ai.hub'))->assertForbidden();
    }

    public function test_the_home_page_shows_both_parts_for_gmu_and_staff(): void
    {
        $gmu = $this->coordinator();
        $this->actingAs($gmu)->get(route('dashboard'))->assertOk()
            ->assertSee('seed grant and donor funding together')->assertSee('Waiting on GMU')
            ->assertSee('Awards at a glance')->assertSee(route('seed.overview'));
        $this->actingAs($gmu)->get(route('seed.overview'))->assertOk();

        $lead = Award::where('status', 'active')->first()->proposal->leadPi;
        $this->actingAs($lead)->get(route('dashboard'))->assertOk()
            ->assertSee('My grants')->assertSee('My applications and proposals')->assertSee('My deliverables');
        $this->actingAs($lead)->get(route('seed.overview'))->assertForbidden();

        $this->actingAs(User::factory()->role('pi')->create())->get(route('dashboard'))->assertOk()
            ->assertSee('Nothing yet')->assertSee('Browse funding calls');

        config(['gmu.external_grants' => false]);
        $this->actingAs($gmu)->get(route('dashboard'))->assertOk()->assertDontSee('seed grant and donor funding together');
    }

    public function test_the_reminder_and_digest_emails_read_as_designed(): void
    {
        $report = Report::with('award.donor', 'award.proposal.leadPi')->whereNotNull('due_date')->first();
        $item = \App\Mail\DeadlineReminderMail::report($report);
        $item['due'] = now()->addDays(10);
        $item['days'] = 10;

        $one = new \App\Mail\DeadlineReminderMail('Dr Test', [$item], 14);
        $one->assertSeeInHtml($report->title . ' due in 10 days')
            ->assertSeeInHtml('Upload the draft report')
            ->assertSeeInHtml($report->award->reference())
            ->assertSeeInHtml('You get this email because you lead');
        $this->assertSame($report->title . ' due in 10 days', $one->envelope()->subject);

        $many = new \App\Mail\DeadlineReminderMail('GMU', [$item, $item], 14, true);
        $many->assertSeeInHtml('2 grant deadlines in the next 14 days')
            ->assertSeeInHtml('The lead PIs have been reminded')
            ->assertSeeInHtml('You get this email as a member of GMU');

        \Illuminate\Support\Facades\Mail::fake();
        $this->artisan('gmu:send-weekly-digest')->assertSuccessful();
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\WeeklyDigestMail::class, function ($mail) {
            $mail->assertSeeInHtml('GMU weekly digest')->assertSeeInHtml('Waiting on GMU')
                ->assertSeeInHtml('Open the GMU dashboard')->assertDontSeeInHtml(' d M Y');

            return true;
        });
    }

    public function test_a_staff_member_with_no_proposals_sees_the_empty_state(): void
    {
        $newcomer = User::factory()->role('pi')->create();

        $this->actingAs($newcomer)->get(route('proposals.index'))->assertOk()
            ->assertSee('My proposals')->assertSee('No proposals yet');
        $this->actingAs($newcomer)->get(route('awards.index'))->assertOk()
            ->assertSee('My awards')->assertSee('No awards yet');
        $this->actingAs($newcomer)->get(route('reports.index'))->assertOk()
            ->assertSee('My reports')->assertSee('No reports due');
    }
}
