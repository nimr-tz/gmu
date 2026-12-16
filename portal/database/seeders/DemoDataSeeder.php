<?php

namespace Database\Seeders;

use App\Models\Award;
use App\Models\AwardCloseout;
use App\Models\Expenditure;
use App\Models\SubAward;
use App\Models\CallInterest;
use App\Models\Donor;
use App\Models\FundingCall;
use App\Models\LibraryItem;
use App\Models\Proposal;
use App\Models\ProposalApproval;
use App\Models\ProposalReview;
use App\Models\ProposalReviewEntry;
use App\Models\Report;
use App\Models\ResearcherProfile;
use App\Models\Role;
use App\Models\User;
use App\Services\ComplianceScheduleGenerator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * A working NIMR portfolio for user acceptance testing (audit finding M19).
 *
 * The database held two accounts and nothing else, so the lifecycle had never
 * been exercised end to end and no screen had ever been seen with real data.
 * This creates a portfolio a Coordinator can walk through: calls at different
 * stages, proposals across the pipeline, live awards with reporting schedules,
 * an overdue report, an ethics approval about to lapse.
 *
 *   php artisan db:seed --class=DemoDataSeeder
 *
 * Everything here is demonstration data. To clear it and start clean:
 *   php artisan migrate:fresh --seed
 */
class DemoDataSeeder extends Seeder
{
    private const PASSWORD = 'GmuDemo!2026';

    public function run(): void
    {
        $this->call(RolesAndAdminSeeder::class);

        $people  = $this->people();
        $donors  = $this->donors();
        $calls   = $this->calls($donors, $people);
        $this->interests($calls, $people);
        $proposals = $this->proposals($calls, $people);
        $this->awards($proposals, $people);
        $this->subAwards($people);
        $this->ledger($people);
        $this->closedOutAward($proposals, $people);
        $this->library($people);
        $this->walkthrough($calls, $proposals, $people);
        $this->otherRoutes($calls, $people);
        $this->foundCalls();

        $this->command?->newLine();
        $this->command?->info('Demo portfolio created.');
        $this->command?->line('  Sign in with any of these; the password is: ' . self::PASSWORD);

        foreach ($people as $key => $user) {
            $this->command?->line(sprintf('    %-22s %s', $user->role?->display_name ?? $key, $user->email));
        }

        $this->command?->newLine();
        $this->command?->line('  The walkthrough (donor funding, call to hand-over) starts from these; run this seeder again to reset them:');
        $this->command?->line('    Call "Maternal and newborn health": 4 staff interested, the coordinator selects up to 2 PIs.');
        $this->command?->line('    "Community perceptions of malaria prevention": Dr Fatuma Mchome builds her team.');
        $this->command?->line('    "Zoonotic spillover surveillance": with GMU, ready to send to the reviewers.');
        $this->command?->line('    "Peer-led retention in adolescent HIV care": round 2, waiting on the budget review.');
        $this->command?->line('    "Viral load monitoring by SMS": with the DRCP to approve (drcp@).');
        $this->command?->line('    "Rabies elimination": approved by the DG; planning uploads the letter and sends it to the PI.');
        $this->command?->line('    Shared by staff: "Country grants for AMR surveillance" waits on GMU to post it or say why not.');
        $this->command?->line('    "Wellcome Africa career development fellowship": PI named to GMU; the coordinator sets them.');
        $this->command?->line('    "NIMR’s laboratory work package": NIMR as partner, with GMU for the coordinator’s check.');
        $this->command?->line('    "Delivering TB vaccines": letter of intent cleared, waiting on the donor’s answer.');
        $this->command?->line('    Found by the call finder: three calls on GMU\'s calls page to check, post or dismiss.');
        $this->command?->newLine();
    }

    /** @return array<string, User> */
    private function people(): array
    {
        // The GMU team under their own names (the owner, 14 Dec 2026), so the team sees the
        // portal as they will use it. Kusa (IT) signs in as the GMU Administrator.
        $definitions = [
            'coordinator' => ['Dr Mgolegrace Smart Mabusi', 'coordinator@nimr.or.tz', 'coordinator', 'Grants Management Unit'],
            'planning'   => ['Donald',             'planning@nimr.or.tz',  'planning_officer',   'Grants Management Unit'],
            'finance'    => ['Polycarp Mareba',    'finance@nimr.or.tz',   'finance_officer',    'Finance'],
            'legal'      => ['Elias Shangali',     'legal@nimr.or.tz',     'legal_officer',      'Legal & Compliance'],
            'scientist'  => ['Dr Amani Massawe',   'scientist@nimr.or.tz', 'research_scientist', 'Muhimbili Centre'],
            'drcp'       => ['Prof Rehema Ulomi',  'drcp@nimr.or.tz',      'drcp',               'Directorate of Research Coordination'],
            'dg'         => ['Prof Said Mwanjala', 'dg@nimr.or.tz',        'dg',                 "Director General's Office"],
            'pi_malaria' => ['Dr Fatuma Mchome',   'f.mchome@nimr.or.tz',  'pi',                 'Amani Centre'],
            'pi_tb'      => ['Dr Baraka Ngowi',    'b.ngowi@nimr.or.tz',   'pi',                 'Kibong\'oto Centre'],
            'pi_hiv'     => ['Dr Zawadi Lyimo',    'z.lyimo@nimr.or.tz',   'pi',                 'Mwanza Centre'],
            'junior_a'   => ['Dr Halima Juma',     'h.juma@nimr.or.tz',    'pi',                 'Mwanza Centre'],
            'junior_b'   => ['Pendo Laizer',       'p.laizer@nimr.or.tz',  'pi',                 'Amani Centre'],
        ];

        // Post and first appointment, so team pages can show years at NIMR and who is junior.
        $service = [
            'pi_malaria' => ['Principal Research Scientist', 2011],
            'pi_tb'      => ['Chief Research Scientist', 2008],
            'pi_hiv'     => ['Senior Research Scientist', 2014],
            'scientist'  => ['Senior Research Scientist', 2012],
            'junior_a'   => ['Research Scientist II', 2023],
            'junior_b'   => ['Research Assistant', 2025],
        ];

        $expertise = [
            'pi_malaria' => ['Malaria', 'Vector control', 'Epidemiology'],
            'pi_tb'      => ['Tuberculosis', 'Drug resistance', 'Clinical trials'],
            'pi_hiv'     => ['HIV', 'Implementation science', 'Adolescent health'],
            'scientist'  => ['Epidemiology', 'Biostatistics', 'One Health'],
        ];

        $people = [];

        foreach ($definitions as $key => [$name, $email, $role, $department]) {
            $user = User::firstOrCreate(
                ['email' => $email],
                [
                    'name'            => $name,
                    'password'        => Hash::make(self::PASSWORD),
                    'role_id'         => Role::where('name', $role)->value('id'),
                    'department'      => $department,
                    'research_center' => $department,
                    'is_active'       => true,
                ]
            );

            // Earlier demo data used other names for the GMU team: rename in place.
            if ($user->name !== $name) {
                $user->update(['name' => $name]);
            }
            if (isset($service[$key]) && ! $user->first_appointment_date) {
                $user->update(['designation' => $service[$key][0], 'first_appointment_date' => $service[$key][1] . '-07-01']);
            }

            if (isset($expertise[$key])) {
                ResearcherProfile::firstOrCreate(['user_id' => $user->id], [
                    'title'           => str_starts_with($name, 'Prof') ? 'Prof.' : 'Dr.',
                    'position'        => 'Research Scientist',
                    'department'      => $department,
                    'research_center' => $department,
                    'bio'             => 'Research scientist at NIMR working on ' . strtolower($expertise[$key][0]) . '.',
                    'expertise_areas' => $expertise[$key],
                    'qualifications'  => [
                        ['degree' => 'PhD', 'field' => $expertise[$key][0], 'institution' => 'MUHAS', 'year' => 2014],
                        ['degree' => 'MSc', 'field' => 'Public Health', 'institution' => 'University of Dar es Salaam', 'year' => 2009],
                    ],
                    'publications'    => [
                        ['title' => 'Trends in ' . $expertise[$key][0] . ' in northern Tanzania', 'journal' => 'Tanzania Journal of Health Research', 'year' => 2023],
                    ],
                ]);
            }

            $people[$key] = $user->load('role');
        }

        return $people;
    }

    /** @return array<string, Donor> */
    private function donors(): array
    {
        $rows = [
            'nih'      => ['National Institutes of Health', 'NIH', 'government', 'United States'],
            'wellcome' => ['Wellcome Trust', 'Wellcome', 'foundation', 'United Kingdom'],
            'gates'    => ['Bill & Melinda Gates Foundation', 'BMGF', 'foundation', 'United States'],
            'edctp'    => ['European & Developing Countries Clinical Trials Partnership', 'EDCTP', 'multilateral', 'Netherlands'],
            'gfund'    => ['The Global Fund', 'GFATM', 'multilateral', 'Switzerland'],
        ];

        $donors = [];

        foreach ($rows as $key => [$name, $acronym, $type, $country]) {
            $donors[$key] = Donor::firstOrCreate(['name' => $name], [
                'acronym'       => $acronym,
                'type'          => $type,
                'country'       => $country,
                'contact_email' => 'grants@' . strtolower($acronym) . '.org',
            ]);
        }

        return $donors;
    }

    /** @return array<string, FundingCall> */
    private function calls(array $donors, array $people): array
    {
        $rows = [
            'vector'   => ['Malaria vector surveillance in East Africa', 'nih', 'Malaria', 30, 'open', 1200000, 'USD'],
            'tb'       => ['Drug-resistant TB: diagnostics and treatment outcomes', 'edctp', 'Tuberculosis', 12, 'open', 900000, 'EUR'],
            'adol'     => ['Adolescent HIV care and retention', 'gates', 'HIV', 55, 'open', 750000, 'USD'],
            'onehealth'=> ['One Health surveillance of zoonotic disease', 'wellcome', 'One Health', 6, 'open', 640000, 'GBP'],
            'systems'  => ['Health systems strengthening in rural districts', 'gfund', 'Health systems', -20, 'closed', 2000000, 'USD'],
            'mnh'      => ['Maternal and newborn health in rural districts', 'gates', 'Maternal and newborn health', 45, 'open', 1500000, 'USD'],
            'climate'  => ['Climate change and vector-borne disease', 'wellcome', 'Malaria', 90, 'open', 800000, 'GBP'],
            'fellow'   => ['Wellcome Africa career development fellowship', 'wellcome', 'Malaria', 60, 'open', 400000, 'GBP'],
            'amr'      => ['Antimicrobial resistance in East African hospitals', 'nih', 'AMR', 40, 'open', 950000, 'USD'],
            'loi'      => ['TB vaccine implementation research', 'edctp', 'Tuberculosis', 100, 'open', 1800000, 'EUR'],
        ];

        $calls = [];

        foreach ($rows as $key => [$title, $donorKey, $theme, $daysToDeadline, $status, $budget, $currency]) {
            $calls[$key] = FundingCall::firstOrCreate(['title' => $title], [
                'donor_id'         => $donors[$donorKey]->id,
                'posted_by'        => $people['planning']->id,
                'description'      => 'Applications are invited for research addressing ' . strtolower($theme)
                                      . ' in Tanzania and the wider East African region.',
                'theme'            => $theme,
                'eligibility'      => 'Open to research institutions in sub-Saharan Africa. NIMR submits one institutional proposal per call.',
                'estimated_budget' => $budget,
                'currency'         => $currency,
                'open_date'        => now()->subDays(max(1, 40 - $daysToDeadline)),
                'deadline'         => now()->addDays($daysToDeadline),
                'initiation_type'  => 'gmu_posted',
                'status'           => $status,
            ]);
        }

        return $calls;
    }

    private function interests(array $calls, array $people): void
    {
        $rows = [
            ['vector', 'pi_malaria', 'selected'],
            ['vector', 'scientist',  'pending'],
            ['tb',     'pi_tb',      'selected'],
            ['adol',   'pi_hiv',     'selected'],
            ['adol',   'pi_malaria', 'selected'],
            ['adol',   'scientist',  'pending'],
            ['adol',   'junior_a',   'pending'],
        ];

        foreach ($rows as [$callKey, $personKey, $status]) {
            CallInterest::updateOrCreate(
                ['funding_call_id' => $calls[$callKey]->id, 'user_id' => $people[$personKey]->id],
                [
                    'motivation'          => 'This call sits squarely within my current research programme and the centre has the field capacity to deliver it.',
                    'relevant_experience' => 'Ten years of field research in this area, including two previously funded studies as lead investigator.',
                    'status'              => $status,
                    'decided_at'          => $status === 'pending' ? null : now()->subDays(5),
                    'decided_by'          => $status === 'pending' ? null : $people['coordinator']->id,
                ]
            );
        }
    }

    /** @return array<string, Proposal> */
    private function proposals(array $calls, array $people): array
    {
        $rows = [
            // key            call        lead PI       status              budget   currency
            'vector_award' => ['vector',   'pi_malaria', 'awarded',          980000,  'USD'],
            'tb_award'     => ['tb',       'pi_tb',      'awarded',          760000,  'EUR'],
            'adol_review'  => ['adol',     'pi_hiv',     'internal_review',  610000,  'USD'],
            'onehealth'    => ['onehealth','pi_tb',      'under_development',420000,  'GBP'],
            'systems_dec'  => ['systems',  'pi_hiv',     'declined',         1500000, 'USD'],
            'concept'      => ['adol',     'pi_malaria', 'concept',          300000,  'USD'],
            'adol_drcp'    => ['adol',     'scientist',  'approved',         450000,  'USD'],
            'one_dg'       => ['onehealth','pi_hiv',     'approved',         380000,  'GBP'],
        ];

        $proposals = [];

        foreach ($rows as $key => [$callKey, $piKey, $status, $budget, $currency]) {
            $proposal = Proposal::firstOrCreate(
                ['funding_call_id' => $calls[$callKey]->id, 'title' => $this->proposalTitle($callKey, $key)],
                [
                    'lead_pi_id'             => $people[$piKey]->id,
                    'assigned_officer_id'    => $people['coordinator']->id,
                    'abstract'               => 'This study will generate the evidence NIMR needs to advise the Ministry of Health on '
                                                . strtolower($calls[$callKey]->theme) . ' policy, working across three research centres.',
                    'initiation_type'        => 'gmu_initiated',
                    'status'                 => $status,
                    'target_submission_date' => $calls[$callKey]->deadline,
                    'submitted_at'           => in_array($status, ['awarded', 'declined', 'submitted'], true) ? now()->subMonths(4) : null,
                    'outcome_date'           => in_array($status, ['awarded', 'declined'], true) ? now()->subMonths(2) : null,
                    'outcome_notes'          => $status === 'declined' ? 'Not funded — the donor cited a crowded portfolio in this area.' : null,
                    'requested_budget'       => $budget,
                    'currency'               => $currency,
                ]
            );

            $this->reviews($proposal, $people, $status);
            $proposals[$key] = $proposal;
        }

        // The proposal in review has its technical review done and the budget still
        // with the finance officer: a half-finished state for the reviewer screens.
        return $proposals;
    }

    private function proposalTitle(string $callKey, string $key): string
    {
        return match ($key) {
            'vector_award' => 'Insecticide resistance mapping in Kigoma and Kagera',
            'tb_award'     => 'Rapid molecular diagnosis of drug-resistant TB in referral hospitals',
            'adol_review'  => 'Peer-led retention in adolescent HIV care in Mwanza',
            'onehealth'    => 'Zoonotic spillover surveillance at livestock-wildlife interfaces',
            'systems_dec'  => 'District health information systems strengthening',
            'adol_drcp'    => 'Viral load monitoring by SMS for adolescents in Dodoma',
            'one_dg'       => 'Rabies elimination through community dog vaccination in Mara',
            default        => 'Community perceptions of malaria prevention in coastal districts',
        };
    }

    private function reviews(Proposal $proposal, array $people, string $status): void
    {
        // Two reviews (the owner, 16 Dec 2026): a scientist and the finance officer.
        $tracks = [
            'technical' => $people['scientist'],
            'budget'    => $people['finance'],
        ];

        $complete = in_array($status, ['awarded', 'declined', 'approved', 'submitted'], true);

        foreach ($tracks as $track => $reviewer) {
            // The in-review proposal deliberately still has budget outstanding.
            $done = $complete || ($status === 'internal_review' && $track !== 'budget');

            ProposalReview::firstOrCreate(
                ['proposal_id' => $proposal->id, 'review_type' => $track],
                [
                    'reviewer_id' => $reviewer->id,
                    'status'      => $done ? 'approved' : 'pending',
                    'assigned_at' => $done ? now()->subMonths(5) : now()->subDays(3),
                    'due_on'      => $done ? now()->subMonths(5)->toDateString() : now()->addDays(4)->toDateString(),
                    'comments'    => $done ? 'Reviewed against the donor guidelines and NIMR research priorities. No blocking concerns.' : null,
                    'score'       => $done ? 8 : null,
                    'reviewed_at' => $done ? now()->subMonths(5) : null,
                ]
            );
        }

        if ($complete) {
            foreach (['drcp' => $people['drcp'], 'dg' => $people['dg']] as $level => $officer) {
                ProposalApproval::firstOrCreate(
                    ['proposal_id' => $proposal->id, 'level' => $level],
                    [
                        'status'                   => 'approved',
                        'decided_by'               => $officer->id,
                        'decided_at'               => now()->subMonths(5),
                        'comments'                 => 'Cleared institutionally.',
                        'letter_of_support_issued' => $level === 'dg',
                    ]
                );
            }
        }
    }

    private function awards(array $proposals, array $people): void
    {
        $generator = app(ComplianceScheduleGenerator::class);

        $rows = [
            'vector_award' => ['NIH-1R01-2024-0917', 'quarterly',   980000, 'USD', -14, 22],
            'tb_award'     => ['EDCTP-RIA-2024-118', 'semi_annual', 760000, 'EUR', -8,  16],
        ];

        foreach ($rows as $proposalKey => [$contract, $frequency, $budget, $currency, $startMonths, $endMonths]) {
            $proposal = $proposals[$proposalKey];

            $award = Award::firstOrCreate(['contract_number' => $contract], [
                'proposal_id'         => $proposal->id,
                'donor_id'            => $proposal->fundingCall->donor_id,
                'title'               => $proposal->title,
                'start_date'          => now()->addMonths($startMonths)->startOfMonth(),
                'end_date'            => now()->addMonths($endMonths)->endOfMonth(),
                'total_budget'        => $budget,
                'currency'            => $currency,
                'status'              => 'active',
                'reporting_frequency' => $frequency,
                'kickoff_date'        => now()->addMonths($startMonths)->addDays(10),
                'notes'               => 'Multi-centre study coordinated from the lead centre.',
            ]);

            $generator->generate($award);

            $categories = [
                ['personnel', 0.45], ['equipment', 0.15], ['travel', 0.1],
                ['consumables', 0.15], ['indirect', 0.15],
            ];

            foreach ($categories as [$category, $share]) {
                $allocated = round($budget * $share, 2);

                $award->budgets()->firstOrCreate(['category' => $category], [
                    'allocated_amount' => $allocated,
                    'spent_amount'     => round($allocated * (0.3 + (crc32($category) % 40) / 100), 2),
                    'currency'         => $currency,
                ]);
            }

            $award->ethicsRenewals()->firstOrCreate(
                ['ethics_number' => 'NIMR/HQ/R.8a/Vol.IX/' . random_int(3000, 3999)],
                [
                    'issuing_body'   => 'NIMR Medical Research Coordinating Committee',
                    'approval_date'  => now()->addMonths($startMonths),
                    // One protocol is inside the renewal window, which is what the
                    // risk engine and the ethics reminders exist to catch.
                    'expiry_date'    => $proposalKey === 'vector_award' ? now()->addDays(24) : now()->addMonths(9),
                    'renewal_status' => 'valid',
                ]
            );

            $award->monitoringVisits()->firstOrCreate(
                ['visit_date' => now()->subMonths(3)->toDateString()],
                [
                    'conducted_by'    => $people['planning']->id,
                    'location'        => 'Field site and centre finance office',
                    'findings'        => 'Study procedures followed the approved protocol. Expenditure records were complete and reconciled to the ledger.',
                    'recommendations' => 'Tighten the filing of consent forms and submit the next financial report a week early.',
                ]
            );
        }

        // These awards started months ago, so their earlier reporting periods
        // should read as filed rather than as a wall of overdue items.
        $leads = [
            'NIH-1R01-2024-0917' => $people['pi_malaria'],
            'EDCTP-RIA-2024-118' => $people['pi_tb'],
        ];

        foreach ($leads as $contract => $lead) {
            Report::whereHas('award', fn($q) => $q->where('contract_number', $contract))
                ->where('status', 'pending')
                ->whereDate('due_date', '<', now())
                ->get()
                ->each(function (Report $report) use ($lead, $people) {
                    $report->update([
                        'status'         => 'approved',
                        'submitted_by'   => $lead->id,
                        'submitted_date' => $report->due_date->copy()->subDays(3),
                        'verified_by'    => $people['finance']->id,
                        'verified_at'    => $report->due_date->copy()->addDays(2),
                        'gmu_comments'   => 'Verified against the ledger and submitted to the donor.',
                    ]);
                });
        }

        // One report left overdue, and one due shortly, so the traffic light,
        // the risk engine and the reminder job all have something real to work
        // with on the dashboard.
        $next = Report::whereHas('award', fn($q) => $q->where('contract_number', 'NIH-1R01-2024-0917'))
            ->where('status', 'pending')
            ->orderBy('due_date')
            ->get();

        $next->get(0)?->update(['due_date' => now()->subDays(11)->toDateString()]);
        $next->get(1)?->update(['due_date' => now()->addDays(9)->toDateString()]);
    }

    /**
     * Pass-through funding to partner institutions — the sector weakness the
     * benchmarking exercise identified, now visible.
     */
    private function subAwards(array $people): void
    {
        $rows = [
            ['NIH-1R01-2024-0917', 'Kilimanjaro Clinical Research Institute', 'institution', 145000, 'active',    true,  true],
            ['NIH-1R01-2024-0917', 'Ifakara Health Institute',               'institution', 98000,  'active',    true,  false],
            ['EDCTP-RIA-2024-118', "Kibong'oto Infectious Diseases Hospital", 'institution', 86000,  'active',    false, false],
            ['EDCTP-RIA-2024-118', 'Amref Health Africa',                     'ngo',         42000,  'completed', true,  true],
        ];

        foreach ($rows as [$contract, $partner, $type, $amount, $status, $dueDiligence, $monitored]) {
            $award = Award::where('contract_number', $contract)->first();

            if (! $award) {
                continue;
            }

            SubAward::firstOrCreate(
                ['award_id' => $award->id, 'partner_name' => $partner],
                [
                    'partner_type'               => $type,
                    'country'                    => 'Tanzania',
                    'contact_person'             => 'Grants Office',
                    'contact_email'              => 'grants@partner.ac.tz',
                    'agreement_number'           => $award->contract_number . '/SUB/' . random_int(10, 99),
                    'amount'                     => $amount,
                    'currency'                   => $award->currency,
                    'disbursed_amount'           => round($amount * ($status === 'completed' ? 1 : 0.45), 2),
                    'start_date'                 => $award->start_date,
                    'end_date'                   => $award->end_date,
                    'status'                     => $status,
                    'reporting_frequency'        => 'quarterly',
                    'next_report_due'            => now()->addDays(21),
                    'due_diligence_completed_on' => $dueDiligence ? $award->start_date : null,
                    'last_monitored_on'          => $monitored ? now()->subMonths(4) : null,
                    'scope_of_work'              => 'Site-level data collection, laboratory processing and community engagement.',
                ]
            );
        }
    }

    /**
     * Transactions behind the budget lines, so spend is traceable and the
     * audit-readiness score has something real to measure.
     */
    private function ledger(array $people): void
    {
        $descriptions = [
            'personnel'   => ['Field team salaries', 'Research assistant stipends', 'Data clerk wages'],
            'equipment'   => ['Laboratory consumables', 'Cold chain maintenance', 'Field tablets'],
            'travel'      => ['Field visit — Kigoma', 'Field visit — Kagera', 'Dissemination workshop travel'],
            'consumables' => ['Reagents and test kits', 'Sample collection supplies'],
            'indirect'    => ['Institutional overhead recovery'],
        ];

        foreach (Award::whereIn('contract_number', ['NIH-1R01-2024-0917', 'EDCTP-RIA-2024-118'])->get() as $award) {
            foreach ($award->budgets as $line) {
                if (Expenditure::where('award_budget_id', $line->id)->exists()) {
                    continue;
                }

                $labels    = $descriptions[$line->category] ?? ['General expenditure'];
                $remaining = (float) $line->spent_amount;
                $entries   = min(count($labels), 3);

                for ($i = 0; $i < $entries; $i++) {
                    $isLast = $i === $entries - 1;
                    $amount = $isLast ? round($remaining, 2) : round($remaining / ($entries - $i) * 0.9, 2);
                    $remaining -= $amount;

                    if ($amount <= 0) {
                        continue;
                    }

                    Expenditure::create([
                        'award_id'         => $award->id,
                        'award_budget_id'  => $line->id,
                        'recorded_by'      => $people['finance']->id,
                        'transaction_date' => now()->subMonths(($i + 1) * 2),
                        'description'      => $labels[$i],
                        // One entry deliberately has no voucher reference, so the
                        // readiness score has something honest to flag.
                        'reference'        => ($line->category === 'travel' && $i === 0) ? null : 'PV-' . random_int(10000, 99999),
                        'amount'           => $amount,
                        'currency'         => $line->currency,
                    ]);
                }
            }
        }
    }

    /**
     * A finished grant with its closeout done, so the eighth process can be
     * seen working rather than described.
     */
    private function closedOutAward(array $proposals, array $people): void
    {
        $proposal = $proposals['systems_dec'] ?? null;

        if (! $proposal) {
            return;
        }

        // Reuse the declined proposal's call for an older, completed award.
        $award = Award::firstOrCreate(['contract_number' => 'GFATM-TZA-2021-402'], [
            'proposal_id'         => $proposal->id,
            'donor_id'            => $proposal->fundingCall->donor_id,
            'title'               => 'District health information systems strengthening (phase 1)',
            'start_date'          => now()->subMonths(40)->startOfMonth(),
            'end_date'            => now()->subMonths(4)->endOfMonth(),
            'total_budget'        => 620000,
            'currency'            => 'USD',
            'status'              => 'completed',
            'reporting_frequency' => 'semi_annual',
            'schedule_generated'  => true,
            'notes'               => 'Closed out and archived; retained as the worked example of workflow D.',
        ]);

        // A grant that was run properly: contract on file, budget reconciled to a
        // ledger, ethics closed with the committee, monitoring on record. This
        // is what a strong audit-readiness score is supposed to look like.
        $contractPath = 'award-contracts/demo-gfatm-402-contract.pdf';

        if (! Storage::disk('local')->exists($contractPath)) {
            Storage::disk('local')->put(
                $contractPath,
                "%PDF-1.4\n% Demonstration contract placeholder for the GMU portfolio.\n"
            );
        }

        $award->forceFill(['signed_contract' => $contractPath])->save();

        $categories = [['personnel', 300000, 297200], ['equipment', 120000, 118600],
                       ['travel', 90000, 88450], ['indirect', 110000, 107200]];

        foreach ($categories as [$category, $allocated, $spent]) {
            $line = $award->budgets()->firstOrCreate(['category' => $category], [
                'allocated_amount' => $allocated,
                'spent_amount'     => $spent,
                'currency'         => $award->currency,
            ]);

            if (! Expenditure::where('award_budget_id', $line->id)->exists()) {
                Expenditure::create([
                    'award_id'         => $award->id,
                    'award_budget_id'  => $line->id,
                    'recorded_by'      => $people['finance']->id,
                    'transaction_date' => now()->subMonths(6),
                    'description'      => ucfirst($category) . ' — consolidated to closeout',
                    'reference'        => 'PV-' . random_int(10000, 99999),
                    'amount'           => $spent,
                    'currency'         => $award->currency,
                ]);
            }
        }

        $award->ethicsRenewals()->firstOrCreate(
            ['ethics_number' => 'NIMR/HQ/R.8a/Vol.VIII/2874'],
            [
                'issuing_body'   => 'NIMR Medical Research Coordinating Committee',
                'approval_date'  => now()->subMonths(40),
                'expiry_date'    => now()->subMonths(3),
                'renewal_status' => 'renewed',
            ]
        );

        foreach ([28, 14] as $monthsAgo) {
            $award->monitoringVisits()->firstOrCreate(
                ['visit_date' => now()->subMonths($monthsAgo)->toDateString()],
                [
                    'conducted_by'    => $people['planning']->id,
                    'location'        => 'District health offices and the project finance unit',
                    'findings'        => 'Data collection followed the approved protocol and expenditure reconciled to the ledger without exception.',
                    'recommendations' => 'Maintain the monthly reconciliation routine through to closeout.',
                ]
            );
        }

        AwardCloseout::firstOrCreate(['award_id' => $award->id], [
            'status'                    => 'completed',
            'final_technical_report_at' => now()->subMonths(3),
            'final_financial_report_at' => now()->subMonths(3),
            'financial_reconciled_at'   => now()->subMonths(2),
            'obligations_completed_at'  => now()->subMonths(2),
            'sub_awards_closed_at'      => now()->subMonths(2),
            'assets_transferred_at'     => now()->subMonths(2),
            'ethics_closed_at'          => now()->subMonths(2),
            'archived_at'               => now()->subMonth(),
            'archive_reference'         => 'GMU/ARCHIVE/2026/GFATM-402',
            'total_expenditure'         => 611450.00,
            'unspent_balance'           => 8550.00,
            'funds_returned'            => 8550.00,
            'funds_returned_on'         => now()->subMonth(),
            'what_went_well'            => 'District teams were trained before the software rollout, so uptake was immediate and data quality held through the whole period.',
            'what_was_difficult'        => 'Procurement of server hardware took seven months against a planned two, which pushed the second phase of rollout into the final year.',
            'recommendations'           => 'Start procurement at contract signature rather than after the inception workshop, and budget for a contingency on any imported equipment.',
            'donor_feedback'            => 'The donor rated reporting timeliness as strong and asked for the lessons on procurement to be shared across the portfolio.',
            'completed_by'              => $people['coordinator']->id,
            'completed_at'              => now()->subMonth(),
        ]);
    }

    private function library(array $people): void
    {
        $items = [
            ['NIMR institutional capability statement', 'capabilities_statement',
             'The National Institute for Medical Research is Tanzania\'s principal public health research institution, established under the NIMR Act [Cap. 59 R.E. 2023]. NIMR operates research centres across the country, coordinating medical research, maintaining national research registration, and advising the Ministry of Health on evidence for policy.'],
            ['Facilities and equipment — molecular laboratories', 'facilities_equipment',
             'NIMR centres maintain BSL-2 molecular laboratories with real-time PCR platforms, sequencing capacity through partner institutions, cold chain to -80C, and secure data management infrastructure administered by the institute\'s IT function.'],
            ['Data management and sharing plan', 'data_management',
             'Study data are collected on encrypted devices, transferred daily to the institutional server, and stored for the period required by the funder and by national regulation. De-identified datasets are shared on request under a data transfer agreement approved by the Medical Research Coordinating Committee.'],
            ['Ethical framework and approvals', 'ethical_framework',
             'All NIMR studies are reviewed by the Medical Research Coordinating Committee. Approvals are renewed annually, adverse events are reported within the timelines set by the committee, and informed consent is administered in Kiswahili and the local language of the study community.'],
        ];

        foreach ($items as [$title, $category, $content]) {
            LibraryItem::firstOrCreate(['title' => $title], [
                'created_by'       => $people['coordinator']->id,
                'category'         => $category,
                'content'          => $content,
                'usage_notes'      => 'Adapt the wording to the donor template; check the figures before each submission.',
                'tags'             => ['institutional', 'boilerplate'],
                'funder_relevance' => 'NIH,Wellcome,EDCTP,Gates',
                'is_approved'      => true,
            ]);
        }
    }

    // ── The walkthrough ─────────────────────────────────────────────────────

    /**
     * The donor funding walkthrough the GMU team is shown (the owner, 14 Dec 2026): one
     * proposal at each step up to the Director General, so each can be demonstrated
     * live. Running the seeder again puts them back where they start.
     */
    private function walkthrough(array $calls, array $proposals, array $people): void
    {
        $calls['adol']->update(['deadline' => now()->addDays(55), 'status' => 'open', 'proposals_allowed' => 3, 'junior_max_years' => 5]);
        $calls['onehealth']->update(['deadline' => now()->addDays(21), 'status' => 'open', 'proposals_allowed' => 2, 'junior_max_years' => 5]);
        $calls['mnh']->update(['deadline' => now()->addDays(45), 'status' => 'open', 'proposals_allowed' => 2, 'junior_max_years' => 5, 'open_date' => now()->subDay()]);
        // A call posted with a later opening date: held, GMU sees it, staff are told that day.
        $calls['climate']->update(['deadline' => now()->addDays(90), 'status' => 'open', 'open_date' => now()->addDays(4)]);

        // Every call gets the suggested date for each step; a live one has been announced.
        foreach ($calls as $call) {
            $call->refresh();
            if ($call->deadline && ($dates = \App\Support\CallDates::suggest($call->open_date ?? now(), $call->deadline))) {
                $call->update($dates + ['announced_at' => $call->isLive() ? ($call->open_date ?? now()) : null, 'interest_reminded_days' => null,
                    'required_documents' => \App\Models\FundingCall::DEFAULT_REQUIRED_DOCUMENTS]);
            }
        }

        // 1. A new call: four staff interested, the coordinator has not selected yet.
        Proposal::withTrashed()->where('funding_call_id', $calls['mnh']->id)->get()->each(function (Proposal $p) {
            $p->documents->each(fn ($d) => Storage::disk('local')->delete($d->file_path));
            $p->forceDelete();
        });
        $why = [
            'pi_hiv'     => ['My adolescent HIV work in Mwanza already runs through the same district clinics, and the retention methods carry over to postnatal care.', 'Lead PI on two Gates-funded implementation studies; eight years running clinic-based cohorts.'],
            'scientist'  => ['Maternal and newborn outcomes are the gap in our district surveillance. I can bring the biostatistics and the routine data.', 'Senior epidemiologist on three multi-site studies; designed the sampling for the national One Health survey.'],
            'pi_malaria' => ['Malaria in pregnancy is a large share of the burden this call targets, and our Amani cohort already follows pregnant women.', 'Principal investigator on the NIH vector award; fifteen years in maternal malaria field studies.'],
            'junior_a'   => ['I want to build my career in maternal health and can coordinate the field work in Mwanza.', 'MSc in epidemiology; coordinated data collection for the adolescent HIV study since 2023.'],
        ];
        // Three would lead for two places (so the coordinator writes a reason); one would join a team.
        $capacity = ['pi_hiv' => ['lead', null], 'scientist' => ['lead', null], 'pi_malaria' => ['lead', null], 'junior_a' => ['join', ['field', 'data']]];
        foreach ($why as $key => [$motivation, $experience]) {
            CallInterest::updateOrCreate(
                ['funding_call_id' => $calls['mnh']->id, 'user_id' => $people[$key]->id],
                ['capacity' => $capacity[$key][0], 'contributions' => $capacity[$key][1], 'motivation' => $motivation, 'relevant_experience' => $experience, 'status' => 'pending', 'gmu_notes' => null, 'pick_reason' => null, 'decided_at' => null, 'decided_by' => null]
            );
        }
        CallInterest::where('funding_call_id', $calls['adol']->id)->where('user_id', $people['junior_a']->id)
            ->update(['capacity' => 'join', 'contributions' => json_encode(['field', 'data']), 'motivation' => $why['junior_a'][0], 'relevant_experience' => $why['junior_a'][1]]);

        // 2. Selected and starting: Dr Fatuma Mchome builds her team (the call needs a junior member).
        //    Finance has joined, a partner from outside NIMR is listed, the first draft is up
        //    but the budget the call asks for is not yet.
        $concept = $this->resetProposal($proposals['concept'], $people, ['lead_pi_id' => $people['pi_malaria']->id, 'status' => 'concept', 'draft_late_told_at' => null]);
        $concept->teamMembers()->create(['user_id' => $people['finance']->id, 'role' => 'finance']);
        $concept->teamMembers()->create(['outside_name' => 'Prof Grace Otieno', 'outside_institution' => 'KEMRI', 'outside_country' => 'Kenya', 'outside_email' => 'g.otieno@kemri.example', 'role' => 'co_investigator']);
        $this->demoDocument($concept, $people['pi_malaria'], 'full_proposal', 'Full proposal narrative', 1, null, 2);

        // 3. With GMU: the PI sent it; the coordinator sends it to the reviewers.
        $one = $this->resetProposal($proposals['onehealth'], $people, ['lead_pi_id' => $people['pi_tb']->id, 'status' => 'under_development', 'ready_for_review_at' => now()->subHours(3)]);
        $one->teamMembers()->create(['user_id' => $people['pi_malaria']->id, 'role' => 'co_investigator']);
        $one->teamMembers()->create(['user_id' => $people['junior_b']->id, 'role' => 'collaborator']);
        $this->demoDocument($one, $people['pi_tb'], 'full_proposal', 'Full proposal narrative', 1, null, 4);
        $this->demoDocument($one, $people['pi_tb'], 'budget', 'Budget and justification', 1, null, 4);

        // 4. In review, round 2: round 1's budget review asked for changes, the coordinator
        //    forwarded it, the PI uploaded v2; the technical review already supports it, and the
        //    finance officer has the budget again, due in five days.
        $adol = $this->resetProposal($proposals['adol_review'], $people, ['lead_pi_id' => $people['pi_hiv']->id, 'status' => 'internal_review', 'review_round' => 2]);
        $adol->teamMembers()->create(['user_id' => $people['junior_a']->id, 'role' => 'co_investigator']);
        $adol->teamMembers()->create(['user_id' => $people['pi_tb']->id, 'role' => 'collaborator']);
        $this->demoDocument($adol, $people['pi_hiv'], 'full_proposal', 'Full proposal narrative', 1, 1, 20);
        $this->demoDocument($adol, $people['pi_hiv'], 'budget', 'Budget and justification', 1, 1, 20);
        $changed = 'Personnel cut to 28% of direct costs: two field assistants moved to the partner budget. Year 2 field allowances now counted once, as the budget review asked.';
        $this->demoDocument($adol, $people['pi_hiv'], 'budget', 'Budget and justification', 2, 2, 6, $changed);
        $this->demoDocument($adol, $people['pi_hiv'], 'full_proposal', 'Full proposal narrative', 2, 2, 6, 'Section 6 (budget narrative) updated to match the revised budget. No other changes.');

        $round1 = [
            ['technical', 'scientist', 'approved', 8, 'The design is sound and the retention outcome is well defined. 600 adolescents across 12 clinics gives enough power for the primary outcome.'],
            ['budget', 'finance', 'needs_revision', 5, 'Personnel is 41% of direct costs; the call caps it at 30%. Field allowances in year 2 are counted twice. Please revise the budget and its justification.'],
        ];
        $forward = $adol->forwards()->create([
            'sent_by' => $people['coordinator']->id, 'sends_back' => true,
            'note' => 'Dear Zawadi, the technical review supports the proposal. The budget review asks for two changes, below. Please upload the revised budget by Friday and send it back to GMU.',
        ]);
        $forward->forceFill(['created_at' => now()->subDays(12), 'updated_at' => now()->subDays(12)])->save();
        foreach ($round1 as [$track, $who, $decision, $score, $comments]) {
            $entry = $adol->reviewEntries()->create(['round' => 1, 'source' => $track, 'author_id' => $people[$who]->id,
                'decision' => $decision, 'comments' => $comments, 'score' => $score, 'proposal_forward_id' => $forward->id]);
            $entry->forceFill(['created_at' => now()->subDays(16), 'updated_at' => now()->subDays(16)])->save();
            if ($decision === 'approved') {
                $adol->reviews()->where('review_type', $track)->update(['reviewer_id' => $people[$who]->id, 'status' => 'approved',
                    'comments' => $comments, 'score' => $score, 'reviewed_at' => now()->subDays(16)]);
            }
        }
        $adol->reviews()->where('review_type', 'budget')->update(['reviewer_id' => $people['finance']->id, 'status' => 'pending', 'comments' => null,
            'score' => null, 'reviewed_at' => null, 'assigned_at' => now()->subDays(6), 'due_on' => now()->addDays(5)->toDateString()]);

        // 5. With the DRCP: both reviews support it and the coordinator sent it up yesterday. Its
        //    call has two more proposals (Dr Zawadi Lyimo's in review, Dr Fatuma Mchome's writing).
        $drcp = $this->resetProposal($proposals['adol_drcp'], $people, ['lead_pi_id' => $people['scientist']->id, 'status' => 'approved']);
        $drcp->update(['review_round' => 1, 'sent_to_drcp_at' => now()->subDay()]);
        $drcp->teamMembers()->create(['user_id' => $people['junior_b']->id, 'role' => 'co_investigator']);
        $drcp->teamMembers()->create(['outside_name' => 'Dr Joseph Mwangi', 'outside_institution' => 'Aga Khan University', 'outside_country' => 'Kenya', 'role' => 'collaborator']);
        $this->demoDocument($drcp, $people['scientist'], 'full_proposal', 'Full proposal narrative', 1, 1, 9);
        $this->demoDocument($drcp, $people['scientist'], 'budget', 'Budget and justification', 1, 1, 9);
        $this->supported($drcp, $people, 4);
        CallInterest::updateOrCreate(['funding_call_id' => $calls['adol']->id, 'user_id' => $people['scientist']->id],
            ['capacity' => 'lead', 'motivation' => 'SMS viral load results reach adolescents faster than clinic visits.', 'relevant_experience' => 'Built the national One Health survey sampling.',
                'status' => 'selected', 'decided_at' => now()->subDays(30), 'decided_by' => $people['coordinator']->id,
                'pick_reason' => 'Three wanted to lead and the call allows three: each brings a different clinic network, so all three were chosen.']);

        // 6. Approved by the Director General yesterday: the planning officer uploads the signed
        //    letter of support and sends it to the PI.
        $dg = $this->resetProposal($proposals['one_dg'], $people, ['lead_pi_id' => $people['pi_hiv']->id, 'status' => 'approved']);
        $dg->update(['review_round' => 1, 'sent_to_drcp_at' => now()->subDays(6)]);
        $dg->teamMembers()->create(['user_id' => $people['junior_a']->id, 'role' => 'co_investigator']);
        $this->demoDocument($dg, $people['pi_hiv'], 'full_proposal', 'Full proposal narrative', 1, 1, 14);
        $this->demoDocument($dg, $people['pi_hiv'], 'budget', 'Budget and justification', 1, 1, 14);
        $this->supported($dg, $people, 8);
        foreach (['drcp' => 3, 'dg' => 1] as $level => $daysAgo) {
            ProposalApproval::create(['proposal_id' => $dg->id, 'level' => $level, 'status' => 'approved', 'decided_by' => $people[$level]->id,
                'decided_at' => now()->subDays($daysAgo), 'letter_of_support_issued' => $level === 'dg']);
        }
    }

    /**
     * The other routes (the owner, 16 Dec 2026): a call a staff member shared, waiting on GMU;
     * a fellowship whose PI the donor named, for the coordinator to set; NIMR's part in a
     * partner bid, with GMU for the coordinator's check; and a letter of intent she cleared,
     * waiting on the donor's answer.
     */
    private function otherRoutes(array $calls, array $people): void
    {
        foreach (['fellow', 'amr', 'loi'] as $key) {
            Proposal::withTrashed()->where('funding_call_id', $calls[$key]->id)->get()->each(function (Proposal $p) {
                $p->documents->each(fn ($d) => Storage::disk('local')->delete($d->file_path));
                $p->forceDelete();
            });
            CallInterest::where('funding_call_id', $calls[$key]->id)->delete();
        }

        \App\Models\SharedCall::query()->delete();
        \App\Models\SharedCall::create(['shared_by' => $people['pi_tb']->id, 'link' => 'https://www.flemingfund.org/grants/country-grants-round-3',
            'donor_name' => 'Fleming Fund', 'title' => 'Country grants for AMR surveillance, round 3', 'deadline' => now()->addDays(38),
            'why' => 'It funds national AMR surveillance labs, and our Kibong’oto lab already does the culture work. It closes in five weeks.']);

        // Named to GMU: never announced, no interest; the coordinator sets the PI.
        $fellow = $calls['fellow'];
        $fellow->update(['pi_route' => 'named', 'interest_deadline' => null, 'announced_at' => null, 'proposals_allowed' => 1,
            'description' => 'Wellcome invited NIMR to put forward the early-career scientist named in its letter for a five-year fellowship.']);

        // NIMR as a partner: Ifakara leads; the coordinator's check only.
        $amr = $calls['amr'];
        $amr->update(['nimr_role' => 'partner', 'lead_institution' => 'Ifakara Health Institute', 'review_due' => null, 'drcp_due' => null, 'dg_due' => null]
            + (\App\Support\CallDates::suggestFor(now()->subDays(20), $amr->deadline, partner: true) ?? []));
        CallInterest::create(['funding_call_id' => $amr->id, 'user_id' => $people['pi_tb']->id, 'capacity' => 'lead', 'status' => 'selected',
            'motivation' => 'Our Kibong’oto lab runs the resistance testing Ifakara needs for the TB arm.', 'relevant_experience' => 'Lead PI on the EDCTP drug-resistant TB award.',
            'decided_at' => now()->subDays(15), 'decided_by' => $people['coordinator']->id]);
        $part = Proposal::create(['funding_call_id' => $amr->id, 'lead_pi_id' => $people['pi_tb']->id, 'assigned_officer_id' => $people['coordinator']->id,
            'title' => 'NIMR’s laboratory work package: AMR in East African hospitals', 'abstract' => 'NIMR runs the TB and gram-negative resistance testing for Ifakara’s bid.',
            'initiation_type' => 'gmu_initiated', 'status' => 'under_development', 'ready_for_review_at' => now()->subHours(5),
            'requested_budget' => 210000, 'currency' => 'USD', 'target_submission_date' => $amr->deadline]);
        $part->teamMembers()->create(['user_id' => $people['junior_b']->id, 'role' => 'co_investigator']);
        $this->demoDocument($part, $people['pi_tb'], 'full_proposal', 'NIMR work package', 1, null, 3);
        $this->demoDocument($part, $people['pi_tb'], 'budget', 'NIMR budget share', 1, null, 3);

        // Two stages: the coordinator cleared the letter of intent; the donor hasn't answered.
        $loi = $calls['loi'];
        $loi->update(['loi_deadline' => now()->addDays(9), 'proposals_allowed' => 1]
            + (\App\Support\CallDates::suggestFor(now()->subDays(25), $loi->deadline, loi: now()->addDays(9)) ?? []));
        CallInterest::create(['funding_call_id' => $loi->id, 'user_id' => $people['pi_malaria']->id, 'capacity' => 'lead', 'status' => 'selected',
            'motivation' => 'The vaccine roll-out uses the same district teams as our malaria cohort.', 'relevant_experience' => 'Fifteen years of field studies.',
            'decided_at' => now()->subDays(20), 'decided_by' => $people['coordinator']->id]);
        $letter = Proposal::create(['funding_call_id' => $loi->id, 'lead_pi_id' => $people['pi_malaria']->id, 'assigned_officer_id' => $people['coordinator']->id,
            'title' => 'Delivering TB vaccines through district health teams', 'abstract' => 'How districts can deliver a new TB vaccine to adolescents and adults.',
            'initiation_type' => 'gmu_initiated', 'status' => 'approved', 'stage' => 'loi', 'review_round' => 0,
            'gmu_checked_at' => now()->subDays(2), 'gmu_checked_by' => $people['coordinator']->id,
            'sent_to_pi_at' => now()->subDays(2), 'sent_to_pi_by' => $people['coordinator']->id, 'loi_sent_at' => now()->subDays(2),
            'requested_budget' => 1500000, 'currency' => 'EUR', 'target_submission_date' => $loi->loi_deadline]);
        $letter->teamMembers()->create(['user_id' => $people['scientist']->id, 'role' => 'co_pi']);
        $this->demoDocument($letter, $people['pi_malaria'], 'letter_of_intent', 'Letter of intent', 1, 0, 4);
        app(\App\Services\DonorProposals::class)->openTracks($part);
        app(\App\Services\DonorProposals::class)->openTracks($letter);
    }

    /**
     * Last Monday's call search (the call finder): three calls waiting for GMU, built through the
     * finder's own checks, so the facts it could confirm and those to check come out as they would.
     */
    private function foundCalls(): void
    {
        \App\Models\FoundCall::query()->delete();
        \App\Models\FinderRun::query()->delete();
        $run = \App\Models\FinderRun::create(['started_at' => now()->previous('Monday')->setTime(5, 0), 'finished_at' => now()->previous('Monday')->setTime(5, 9),
            'status' => 'done', 'searches' => 24, 'input_tokens' => 412000, 'output_tokens' => 18500, 'filtered' => [
                ['title' => 'Global health research fellowships 2026', 'link' => 'https://example.org/fellowships-2026', 'reason' => 'its deadline has passed'],
            ]]);
        $finder = app(\App\Services\CallFinder::class);
        $d = fn (int $days) => now()->addDays($days);

        foreach ([
            ['Implementation research on maternal and newborn health, 2027 round', 'Bill & Melinda Gates Foundation', 'https://www.gatesfoundation.org/grants/calls/mnh-implementation-2027', 'GF-MNH-27',
                $d(52), 'Full applications must be received by 17:00 GMT on ' . $d(52)->format('j F Y') . '.', '250000', 'USD', 'Awards of up to USD 250,000 over 24 months.',
                'limited', 1, 'Each eligible institution may submit only one application.', 'one', '', 'Applications are made in a single stage.',
                'yes', 'Public research institutions in sub-Saharan Africa.', 'Open to public research institutions based in sub-Saharan Africa.',
                'Studies that test ways to deliver proven maternal and newborn care in public health facilities.', 'Matches NIMR’s maternal and child health and health systems work.', 'Maternal, newborn and child health'],
            ['Malaria vector control: new tools for residual transmission', 'National Institutes of Health', 'https://grants.nih.gov/funding/rfa-ai-27-014', 'RFA-AI-27-014',
                $d(33), 'Application due date: ' . $d(33)->format('F j, Y') . ', by 5:00 PM local time of applicant organization.', '', '', '',
                'no_limit', 0, 'There is no limit on the number of applications an institution may submit.', 'one', '', 'Applications are submitted in one stage.',
                'check', 'Foreign institutions may apply; a US partner is encouraged.', 'Non-domestic (non-U.S.) entities (foreign institutions) are eligible to apply.',
                'Field trials of tools that reduce malaria transmission by mosquitoes that bite outdoors.', 'Matches NIMR’s malaria and vector research at Amani.', 'Malaria and its vectors'],
            ['One Health approaches to antimicrobial resistance', 'Wellcome Trust', 'https://wellcome.org/grant-funding/schemes/one-health-amr', '',
                $d(80), 'Full proposals are due in the spring.', '1500000', 'GBP', 'Up to £1.5 million for up to five years.',
                'not_stated', 0, '', 'letter_of_intent_first', $d(20)->toDateString(), 'Applicants first submit a short pre-proposal; shortlisted teams are invited to a full proposal.',
                'check', 'Research organisations in low- and middle-income countries.', 'Lead applicants must be based at an eligible research organisation in a low- or middle-income country.',
                'Research on how resistance spreads between people, animals and the environment.', 'Matches NIMR’s One Health and antimicrobial resistance work.', 'Antimicrobial resistance'],
        ] as [$title, $funder, $link, $ref, $deadline, $dq, $amount, $cur, $aq, $limit, $count, $lq, $stages, $loi, $sq, $apply, $elig, $eq, $funds, $fits, $theme]) {
            $finder->take(['title' => $title, 'funder' => $funder, 'link' => $link, 'reference' => $ref, 'opens' => '', 'deadline' => $deadline->toDateString(),
                'deadline_quote' => $dq, 'amount' => $amount, 'currency' => $cur, 'amount_quote' => $aq, 'per_institution' => $limit, 'per_institution_count' => $count,
                'per_institution_quote' => $lq, 'stages' => $stages, 'loi_deadline' => $loi, 'stages_quote' => $sq, 'can_nimr_apply' => $apply, 'eligibility' => $elig,
                'eligibility_quote' => $eq, 'what_it_funds' => $funds, 'why_it_fits' => $fits, 'theme' => $theme, 'sources' => []], $run);
        }
        \App\Models\FoundCall::query()->update(['created_at' => $run->started_at]);
    }

    /** Both reviews support it: Dr Fatuma Mchome on the science, the finance officer on the budget. */
    private function supported(Proposal $proposal, array $people, int $daysAgo): void
    {
        foreach (['technical' => 'pi_malaria', 'budget' => 'finance'] as $track => $who) {
            $proposal->reviews()->updateOrCreate(['review_type' => $track], ['reviewer_id' => $people[$who]->id, 'status' => 'approved',
                'comments' => 'Supports it.', 'assigned_at' => now()->subDays($daysAgo + 5), 'due_on' => now()->subDays($daysAgo)->toDateString(), 'reviewed_at' => now()->subDays($daysAgo)]);
        }
    }

    /** Put a walkthrough proposal back to a clean start: no team, files, reviews or history. */
    private function resetProposal(Proposal $proposal, array $people, array $state): Proposal
    {
        $proposal->documents->each(fn ($d) => Storage::disk('local')->delete($d->file_path));
        $proposal->documents()->delete();
        $proposal->teamMembers()->delete();
        $proposal->reviewEntries()->delete();
        $proposal->forwards()->delete();
        $proposal->approvals()->delete();
        $proposal->reviews()->whereNotIn('review_type', array_keys(Proposal::TRACKS))->delete();
        $proposal->reviews()->update(['reviewer_id' => null, 'status' => 'pending', 'comments' => null, 'score' => null, 'reviewed_at' => null, 'due_on' => null, 'assigned_at' => null, 'declined_reason' => null, 'late_told_at' => null]);

        $proposal->update($state + [
            'assigned_officer_id' => $people['coordinator']->id,
            'target_submission_date' => $proposal->fundingCall?->fresh()->deadline,
            'review_round' => 0, 'ready_for_review_at' => null, 'returned_at' => null, 'sent_to_drcp_at' => null,
            'team_note' => null, 'team_note_by' => null, 'team_note_at' => null, 'forward_draft' => null, 'forward_draft_by' => null,
            'submitted_at' => null, 'outcome_date' => null, 'outcome_notes' => null, 'sent_to_pi_at' => null, 'sent_to_pi_by' => null,
            'stage' => null, 'gmu_checked_at' => null, 'gmu_checked_by' => null, 'loi_sent_at' => null, 'loi_outcome' => null, 'loi_outcome_at' => null,
        ]);

        return $proposal->fresh();
    }

    private function demoDocument(Proposal $proposal, User $by, string $type, string $title, int $version, ?int $round, int $daysAgo, ?string $changed = null): void
    {
        $path = 'proposal-documents/demo-' . $proposal->id . '-' . $type . '-v' . $version . '.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\n% Demonstration placeholder: " . $title . ' v' . $version . "\n");

        $document = $proposal->documents()->create([
            'uploaded_by' => $by->id, 'document_type' => $type, 'title' => $title,
            'file_path' => $path, 'file_name' => str_replace(' ', '-', strtolower($title)) . '-v' . $version . '.pdf',
            'file_size' => 184320 + $version * 2048, 'version' => $version, 'change_note' => $changed, 'review_round' => $round,
        ]);
        $document->forceFill(['created_at' => now()->subDays($daysAgo), 'updated_at' => now()->subDays($daysAgo)])->save();
    }
}
