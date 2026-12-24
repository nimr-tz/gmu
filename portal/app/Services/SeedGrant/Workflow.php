<?php

namespace App\Services\SeedGrant;

use App\Models\Seed\SeedApplication;
use App\Models\Seed\SeedScreening;
use App\Models\Seed\SeedApproval;
use App\Models\Seed\SeedCall;
use App\Models\Seed\SeedReview;
use App\Models\Seed\SeedReviewerAssignment;
use App\Models\Seed\SeedReviewRound;
use App\Mail\SeedGrantNotice;
use App\Models\User;
use App\Services\Notifier;
use App\Support\NameCheck;
use App\Support\ResultLetter;
use App\Support\Shortlist;
use App\Support\SeedGrant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Every change of state in a seed grant application goes through here: the
 * checks the call document requires, the status change, and who is told.
 * Controllers authorise and collect input; this decides.
 */
class Workflow
{
    /** Reviewers each round needs before GMU can send it out. */
    public const MIN_REVIEWERS = 2;

    /** Full proposals: review and response windows in days. */
    public const REVIEW_DAYS = 14;
    public const RESPONSE_DAYS = 14;

    /**
     * Concept notes (owner, 15 Dec 2026): two reviewers, A and B, sent together,
     * each with 48 hours from that moment (the team, 21 Dec 2026). When a reviewer's
     * time runs out before they submit, the portal takes the note back from them
     * (releaseOverdue) and GMU picks someone else. GMU is told if a reviewer has not
     * opened it after 24 hours; the reviewer is reminded with 24 hours left.
     */
    public const SLOTS = ['A', 'B'];
    public const REVIEW_HOURS = 48;
    public const REMIND_HOURS_LEFT = 24;
    public const UNOPENED_HOURS = 24;

    public function __construct(private Notifier $notifier) {}

    // ── Applicant ───────────────────────────────────────────────────────────

    public function start(User $pi, SeedCall $call): SeedApplication
    {
        if (! $call->acceptingConceptNotes()) {
            $this->fail('call', 'This call is not accepting concept notes.');
        }

        $existing = SeedApplication::where('seed_call_id', $call->id)->where('pi_id', $pi->id)->first();
        if ($existing) {
            return $existing;
        }

        $this->assertEligible($pi, $call);

        return DB::transaction(function () use ($pi, $call) {
            $next = SeedApplication::where('seed_call_id', $call->id)->lockForUpdate()->count() + 1;

            $application = new SeedApplication();
            $application->seed_call_id = $call->id;
            $application->pi_id = $pi->id;
            $application->reference = sprintf('SG-%s-%03d', $call->code, $next);
            $application->status = SeedGrant::DRAFT;
            $application->save();

            return $application;
        });
    }

    /** Replace the budget lines for a stage with the rows given, dropping empty ones. */
    public function saveBudget(SeedApplication $application, string $stage, array $rows): void
    {
        DB::transaction(function () use ($application, $stage, $rows) {
            $application->budgetItems()->where('stage', $stage)->delete();

            $position = 0;
            foreach ($rows as $row) {
                $item = trim((string) ($row['item'] ?? ''));
                $amounts = $stage === 'concept'
                    ? ['q1' => $this->amount($row['amount'] ?? 0), 'q2' => 0, 'q3' => 0, 'q4' => 0]
                    : ['q1' => $this->amount($row['q1'] ?? 0), 'q2' => $this->amount($row['q2'] ?? 0),
                       'q3' => $this->amount($row['q3'] ?? 0), 'q4' => $this->amount($row['q4'] ?? 0)];

                if ($item === '' && array_sum($amounts) === 0) {
                    continue;
                }

                $application->budgetItems()->create($amounts + [
                    'stage'    => $stage,
                    'category' => $stage === 'proposal' ? ($row['category'] ?? null) : null,
                    'item'     => mb_substr($item, 0, 255),
                    'position' => $position++,
                ]);
            }
        });

        $application->unsetRelation('budgetItems');
    }

    public function submitConcept(SeedApplication $application): void
    {
        $this->assertStatus($application, [SeedGrant::DRAFT]);
        $this->assertEligible($application->pi, $application->call);

        // A concept note GMU returned for correction may come back after the deadline.
        $returned = $this->wasReturned($application);
        if (! $application->call->acceptingConceptNotes() && ! $returned) {
            $this->fail('call', 'The concept note deadline has passed.');
        }

        $this->assertComplete($application, 'concept');

        $application->status = SeedGrant::SUBMITTED;
        $application->concept_submitted_at = now();
        $application->save();

        $this->tell($this->gmu(), 'seed_submitted', ($returned ? 'Corrected concept note to screen: ' : 'Concept note to screen: ') . $application->reference,
            $application->pi->name . ($returned ? ' corrected and resubmitted “' : ' submitted “') . $application->title . '”. It is waiting for GMU screening.', $application);
    }

    public function submitProposal(SeedApplication $application): void
    {
        $this->assertStatus($application, [SeedGrant::SHORTLISTED]);

        if (! $application->call->acceptingProposals()) {
            $this->fail('call', 'The full proposal deadline has passed.');
        }

        $this->assertComplete($application, 'proposal');

        $application->status = SeedGrant::PROPOSAL_SUBMITTED;
        $application->proposal_submitted_at = now();
        $application->save();

        $this->tell($this->gmu(), 'seed_submitted', 'Full proposal received: ' . $application->reference,
            $application->pi->name . ' submitted the full proposal. Assign reviewers to start the scored review.', $application);
    }

    /** The applicant answers a "revise" decision; the same reviewers look again. */
    public function resubmit(SeedApplication $application, string $response): SeedReviewRound
    {
        $round = $application->roundAwaitingResponse();
        if (! $round) {
            $this->fail('response', 'There is no revision request to respond to.');
        }
        if (trim($response) === '') {
            $this->fail('response', 'Tell the reviewers what you changed.');
        }

        $stage = $round->stage;
        $this->assertComplete($application, $stage);

        return DB::transaction(function () use ($application, $round, $response, $stage) {
            $round->update(['response' => trim($response), 'responded_at' => now()]);

            $next = $application->rounds()->create([
                'stage'    => $stage,
                'number'   => $round->number + 1,
                'due_at'   => $stage === 'concept' ? null : now()->addDays(self::REVIEW_DAYS)->toDateString(),
                'snapshot' => $this->snapshot($application, $stage),
            ]);

            $application->status = $stage === 'concept' ? SeedGrant::CONCEPT_REVIEW : SeedGrant::PROPOSAL_REVIEW;
            $application->save();
            $application->unsetRelation('rounds');
            $check = '';

            if ($stage === 'concept') {
                $check = $this->newNameMatches($application, $round);
                // The same two reviewers, with a fresh 48 hours each.
                $application->assignments()->where('stage', 'concept')->active()
                    ->update(['sent_at' => now(), 'due_at' => $ends = now()->addHours(self::REVIEW_HOURS), 'opened_at' => null]);
                $application->unsetRelation('assignments');
                $this->tell($this->reviewers($application, $stage), 'seed_review', 'Revised concept note to review: ' . $application->reference,
                    'The applicant has revised the concept note you reviewed. Please review it again. ' . $this->timeGiven($ends), $application);
            } else {
                $this->tell($this->reviewers($application, $stage), 'seed_review', 'Revised ' . $stage . ' to review: ' . $application->reference,
                    'The applicant has responded to round ' . $round->number . '. Please review round ' . $next->number . ' by ' . $next->due_at->format('j M Y') . '.', $application);
            }
            $this->tell($this->gmu(), 'seed_resubmitted', 'Revision received: ' . $application->reference,
                'Round ' . $next->number . ' is open with the same reviewers.' . $check, $application);

            return $next;
        });
    }

    // ── GMU ─────────────────────────────────────────────────────────────────

    /**
     * Administrative screening. The portal checks the facts (screeningFacts)
     * and GMU records one of three results. Since 15 Dec 2026 the page asks no
     * judgement questions (the owner: the decision is enough); $checks stays for
     * older records and any caller that still sends answers.
     *   eligible    on to reviewers; only when every fact is met and every judgement sent is yes
     *   return      back to the applicant to correct the chosen sections and resubmit
     *   ineligible  closed; the applicant reads the note as the reason
     *
     * @param  array<string,bool>    $checks    judgement key => yes (true) or no (false)
     * @param  array<string,string>  $reasons   judgement key => why it is no
     * @param  array<int,string>     $sections  on a return, the sections to correct (keys of SeedScreening::sectionOptions)
     */
    public function screen(SeedApplication $application, User $by, array $checks, string $result, ?string $note, array $reasons = [], array $sections = []): void
    {
        $this->assertStatus($application, [SeedGrant::SUBMITTED]);

        if (! in_array($result, ['eligible', 'return', 'ineligible'], true)) {
            $this->fail('result', 'Choose eligible, return for correction, or not eligible.');
        }
        $checks = array_map(fn ($v) => (bool) $v, array_intersect_key($checks, $this->screeningJudgements($application)));
        foreach ($checks as $key => $yes) {
            if (! $yes && blank($reasons[$key] ?? null)) {
                $this->fail("reasons.{$key}", 'Say why, in a sentence the applicant can read.');
            }
        }
        if ($result === 'eligible') {
            $unmet = collect($this->screeningFacts($application))->reject(fn ($f) => $f['ok'])->pluck('label');
            if ($unmet->isNotEmpty()) {
                $this->fail('result', 'It cannot be marked eligible: the portal’s check of ' . mb_strtolower($unmet->implode(', ')) . ' is not met.');
            }
            if (in_array(false, $checks, true)) {
                $this->fail('result', 'It can be marked eligible only when every judgement is yes.');
            }
        }
        $sections = array_values(array_intersect(array_keys(SeedScreening::sectionOptions($application->call->form())), $sections));
        if ($result === 'return' && $sections === []) {
            $this->fail('sections', 'Choose the sections the applicant should correct.');
        }
        if ($result !== 'eligible' && blank($note)) {
            $this->fail('screening_note', $result === 'return'
                ? 'Tell the applicant what to correct.'
                : 'Give the applicant the reason it is not eligible.');
        }

        DB::transaction(function () use ($application, $by, $checks, $result, $note, $reasons, $sections) {
            // The record for good; the columns on the application hold only the latest.
            $application->screenings()->create([
                'submitted_at' => $application->concept_submitted_at,
                'result'       => $result,
                'checks'       => $checks,
                'reasons'      => array_intersect_key($reasons, array_filter($checks, fn ($yes) => ! $yes)) ?: null,
                'sections'     => $result === 'return' ? $sections : null,
                'note'         => $note,
                'screened_by'  => $by->id,
            ]);
            $application->unsetRelation('screenings');

            $application->screening_checks = $checks;
            $application->screening_note = $note;
            $application->screened_by = $by->id;
            $application->screened_at = now();
            $application->status = match ($result) {
                'eligible'   => SeedGrant::SCREENED,
                'return'     => SeedGrant::DRAFT,
                'ineligible' => SeedGrant::INELIGIBLE,
            };
            $application->save();
        });

        $named = $this->sectionPhrase($sections);
        [$title, $message] = match ($result) {
            'eligible'   => ['Your concept note passed screening',
                             'GMU found ' . $application->reference . ' eligible and complete. GMU now sends it to two reviewers, who read it without your name. You will hear here and by email when GMU decides.'],
            'return'     => ['GMU has asked for changes to ' . $named,
                             'GMU returned ' . $application->reference . ' for you to correct ' . $named . ' and submit again: ' . $note],
            'ineligible' => ['Your concept note is not eligible',
                             'GMU found ' . $application->reference . ' not eligible: ' . $note],
        };
        $this->tell($application->pi, 'seed_screened', $title, $message, $application);
    }

    /** "section A" or "sections A, B3 and C". */
    public function sectionPhrase(array $sections): string
    {
        $sections = array_values($sections);
        if (count($sections) <= 1) {
            return 'section ' . ($sections[0] ?? '');
        }
        $last = array_pop($sections);

        return 'sections ' . implode(', ', $sections) . ' and ' . $last;
    }

    /**
     * What GMU judges at screening, as key => [title, question]. Asked as yes
     * or no; a no needs a reason. The mentor is judged only when the call asks
     * for one.
     *
     * @return array<string,array{0:string,1:string}>
     */
    public function screeningJudgements(SeedApplication $application): array
    {
        $form = $application->call->form();
        $max = SeedGrant::CONCEPT_MAX_PAGES;

        return array_filter([
            'mentor' => $form->mentorWords() !== null
                ? ['Mentor suitable', 'An experienced NIMR scientist with expertise relevant to the study?'] : null,
            'pages'  => ["Within {$max} pages", 'About ' . $application->pageEstimate('concept') . ' pages by the portal’s estimate'],
            'scope'  => ['Fits the call’s scope', 'Is this the research the call funds?'],
        ]);
    }

    /**
     * The eligibility facts the portal checks for GMU at screening, each with
     * its evidence. GMU reads these; it doesn't tick them. Judged against the
     * application's own call, and service against the day it was sent.
     *
     * @return array<string,array{label:string,value:string,evidence:string,ok:bool}>
     */
    public function screeningFacts(SeedApplication $application): array
    {
        $application->loadMissing(['pi', 'call', 'budgetItems']);
        $pi = $application->pi;
        $call = $application->call;
        $form = $call->form();
        $sentAt = $application->concept_submitted_at ?? now();
        $fact = fn (string $label, string $value, string $evidence, bool $ok) => compact('label', 'value', 'evidence', 'ok');

        $facts['staff'] = $fact('Employment',
            $pi->employment_type ? User::EMPLOYMENT_TYPES[$pi->employment_type] . ' staff' : 'Not recorded',
            'Permanent or contract staff may apply', (bool) $pi->employment_type);

        if (($years = $form->serviceYears()) !== null) {
            $first = $pi->first_appointment_date;
            $since = $first?->diff($sentAt);
            $facts['service'] = $fact('Years at NIMR',
                $since ? "{$since->y} y {$since->m} m" : 'Not recorded',
                $first ? 'First appointed ' . $first->format('j M Y') . ' · limit ' . $years . ' years' : 'No first appointment date in the profile',
                $first !== null && $first->copy()->addYears($years)->gt($sentAt));
        }

        $total = $application->budgetTotal('concept');
        $facts['budget'] = $fact('Budget', SeedGrant::tzs($total),
            'Range ' . number_format($call->min_amount) . ' to ' . number_format($call->max_amount),
            $total >= $call->min_amount && $total <= $call->max_amount);

        $problems = array_diff_key($this->completenessProblems($application, 'concept'),
            array_flip(['budget', 'declarations', 'prior_grant', 'prior_grant_details']));
        $facts['complete'] = $fact('Word limits',
            $problems ? count($problems) . ' ' . Str::plural('answer', count($problems)) . ' to fix' : 'All ' . count($form->sections('concept')) . ' answers within limits',
            $problems ? reset($problems) : 'Every section answered', $problems === []);

        if ($prior = $form->priorGrant()) {
            $answer = $application->priorLargeGrant();
            $facts['prior'] = $fact('Earlier grant',
                ['no' => 'None over USD ' . number_format($prior['usd']), 'yes' => 'Yes, disclosed in section A'][$answer] ?? 'Not answered',
                'As the applicant declared', $answer !== null);
        }

        $asked = count($form->declarations());
        $ticked = count(array_intersect(array_keys($form->declarations()), $application->declarations()));
        $facts['declaration'] = $fact('Declaration', "{$ticked} of {$asked} ticked", 'Section E', $ticked >= $asked);

        return $facts;
    }

    /** GMU sent this concept note back for correction and it has not been resubmitted yet. */
    public function wasReturned(SeedApplication $application): bool
    {
        return $application->status === SeedGrant::DRAFT && $application->screened_at !== null;
    }

    public function assignReviewer(SeedApplication $application, User $reviewer, User $by): SeedReviewerAssignment
    {
        $stage = $application->stage();
        if ($stage === 'concept') {
            $this->fail('reviewer_id', 'Concept notes go to Reviewer A and Reviewer B together: pick them both, then send.');
        }
        $this->assertStatus($application, $stage === 'concept'
            ? [SeedGrant::SCREENED, SeedGrant::CONCEPT_REVIEW, SeedGrant::CONCEPT_REVISION]
            : [SeedGrant::PROPOSAL_SUBMITTED, SeedGrant::PROPOSAL_REVIEW, SeedGrant::PROPOSAL_REVISION]);

        if ($reviewer->id === $application->pi_id) {
            $this->fail('reviewer_id', 'An applicant cannot review their own application.');
        }
        if ($why = $this->reviewerExclusion($reviewer, $application)) {
            $this->fail('reviewer_id', $reviewer->name . ' cannot review: ' . $why);
        }
        if (! $reviewer->is_active) {
            $this->fail('reviewer_id', 'That account is deactivated.');
        }

        $existing = $application->assignments()->where('stage', $stage)->where('reviewer_id', $reviewer->id)->first();
        if ($existing && $existing->removed_at === null) {
            $this->fail('reviewer_id', $reviewer->name . ' is already a reviewer on this application.');
        }
        $warning = $this->nameFlag($reviewer, $application)['text'] ?? null;

        if ($existing) {
            $existing->update(['removed_at' => null, 'coi_status' => 'pending', 'coi_note' => null, 'coi_declared_at' => null, 'assigned_by' => $by->id, 'name_warning' => $warning]);
            $assignment = $existing;
        } else {
            $used = $application->assignments()->where('stage', $stage)->count();
            $assignment = $application->assignments()->create([
                'stage'       => $stage,
                'reviewer_id' => $reviewer->id,
                'label'       => chr(ord('A') + min($used, 25)),
                'coi_status'  => 'pending',
                'assigned_by' => $by->id,
                'name_warning' => $warning,
            ]);
        }
        $application->unsetRelation('assignments');

        $this->tell($reviewer, 'seed_review', 'Review request: ' . $application->reference,
            'GMU has asked you to review an internal grant ' . $stage . '. First declare whether you have any conflict of interest.', $application);

        return $assignment;
    }

    /**
     * Who may never review in this call, whatever they declare: anyone leading
     * an application in the same call (they would be judging a competitor),
     * and the DRCP and DG, who decide on the recommendations afterwards.
     */
    public function reviewerExclusion(User $user, SeedApplication $application): ?string
    {
        if ($user->hasAnyRole(['drcp', 'dg'])) {
            return 'the DRCP and the Director General approve the results, so they do not review.';
        }
        if ($user->isOnlySystemAdmin()) {
            return 'a System administrator account takes no part in calls.';
        }
        if (SeedApplication::where('seed_call_id', $application->seed_call_id)->where('pi_id', $user->id)->exists()) {
            return 'they have their own application in this call.';
        }

        return null;
    }

    /** Ids of everyone reviewerExclusion() rules out for this call. */
    public function excludedReviewerIds(SeedApplication $application)
    {
        return SeedApplication::where('seed_call_id', $application->seed_call_id)->pluck('pi_id')
            ->merge(User::holding(['drcp', 'dg'])->pluck('id'))
            ->merge(User::holding(\App\Models\Role::ADMIN)->get()->filter->isOnlySystemAdmin()->pluck('id'))
            ->unique()->values();
    }

    public function removeReviewer(SeedReviewerAssignment $assignment): void
    {
        $assignment->update(['removed_at' => now()]);
    }

    /**
     * The note as it goes to the reviewers in a round: title, sections, tick-box
     * answers and budget lines. Kept on the round, as the application keeps only its latest text.
     */
    public function snapshot(SeedApplication $application, string $stage): array
    {
        $application->unsetRelation('budgetItems');
        $form = $application->call->form();

        return [
            'title'    => (string) $application->title,
            'sections' => collect($form->sections($stage))->keys()->mapWithKeys(fn ($key) => [$key => $application->sectionText($stage, $key)])->all(),
            'choices'  => $stage === 'concept' ? collect($form->choices())->keys()->mapWithKeys(fn ($key) => [$key => $application->choice($key)])->all() : [],
            'budget'   => $application->budgetLines($stage)->map(fn ($line) => [$line->item, $line->total()])->values()->all(),
            // For the reviewer name check only; never shown to reviewers.
            'people'   => ['mentor' => $application->mentor_name, 'co_investigators' => $application->conceptField('co_investigators')],
        ];
    }

    /**
     * What changed in the note since the round before this one: section keys,
     * plus 'title' and 'budget'. Null when either round was sent before notes were
     * kept, so nothing can be said either way.
     *
     * @return string[]|null
     */
    public function changedSince(SeedReviewRound $round): ?array
    {
        $before = $round->number > 1
            ? $round->application->stageRounds($round->stage)->firstWhere('number', $round->number - 1)?->snapshot
            : null;
        $now = $round->snapshot;
        if (! $before || ! $now) {
            return null;
        }

        $changed = [];
        if (($before['title'] ?? '') !== ($now['title'] ?? '')) {
            $changed[] = 'title';
        }
        foreach ($now['sections'] ?? [] as $key => $text) {
            $choiceMoved = ($before['choices'][$key] ?? null) !== ($now['choices'][$key] ?? null);
            if (trim((string) ($before['sections'][$key] ?? '')) !== trim((string) $text) || $choiceMoved) {
                $changed[] = $key;
            }
        }
        if (($before['budget'] ?? []) !== ($now['budget'] ?? [])) {
            $changed[] = 'budget';
        }

        return $changed;
    }

    // ── Concept review: Reviewer A and B together ─────────────────────

    /**
     * The two slots of a concept note's review, each holding its reviewer on
     * the panel now (or null while it is empty).
     *
     * @return array<string, ?SeedReviewerAssignment>
     */
    public function conceptSlots(SeedApplication $application): array
    {
        $active = $application->assignments()->where('stage', 'concept')->active()->with('reviewer')->get();

        return collect(self::SLOTS)->mapWithKeys(fn ($label) => [$label => $active->firstWhere('label', $label)])->all();
    }

    /**
     * GMU sends the concept note to its reviewers: both slots at once, or the
     * one left empty when a reviewer was withdrawn or could not review it.
     * Sending is assigning: each reviewer is told once, and their 48 hours start.
     *
     * @param  array<string, int|string|null>  $picks  slot => user id
     */
    public function sendToReviewers(SeedApplication $application, array $picks, User $by): void
    {
        $this->assertStatus($application, [SeedGrant::SCREENED, SeedGrant::CONCEPT_REVIEW]);

        $slots = $this->conceptSlots($application);
        $empty = array_keys(array_filter($slots, fn ($a) => $a === null));
        if (! $empty) {
            $this->fail('reviewers', 'Reviewer A and Reviewer B are both assigned.');
        }

        $chosen = [];
        $errors = [];
        foreach ($empty as $label) {
            $user = filled($picks[$label] ?? null) ? User::find($picks[$label]) : null;
            if (! $user) {
                $errors['reviewers.' . $label] = 'Pick Reviewer ' . $label . '.';
                continue;
            }
            if ($why = $this->cannotReview($user, $application)) {
                $errors['reviewers.' . $label] = $user->name . ' cannot review this: ' . $why;
                continue;
            }
            $chosen[$label] = $user;
        }
        $onPanel = collect($slots)->filter()->pluck('reviewer_id');
        $ids = collect($chosen)->pluck('id');
        if (! $errors && ($ids->duplicates()->isNotEmpty() || $ids->intersect($onPanel)->isNotEmpty())) {
            $errors['reviewers'] = 'Reviewer A and Reviewer B must be two different people.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($application, $chosen, $by) {
            if (! $application->openRound('concept')) {
                $application->rounds()->create(['stage' => 'concept', 'number' => ($application->latestRound('concept')?->number ?? 0) + 1,
                    'snapshot' => $this->snapshot($application, 'concept')]);
            }

            foreach ($chosen as $label => $user) {
                $fields = [
                    'label' => $label, 'coi_status' => 'none', 'coi_note' => null, 'coi_declared_at' => null,
                    'assigned_by' => $by->id, 'sent_at' => now(), 'due_at' => $ends = now()->addHours(self::REVIEW_HOURS), 'opened_at' => null,
                    'removed_at' => null, 'released_at' => null, 'declined_at' => null, 'decline_note' => null,
                    'name_warning' => $this->nameFlag($user, $application)['text'] ?? null,
                ];
                $existing = $application->assignments()->where('stage', 'concept')->where('reviewer_id', $user->id)->first();
                $existing ? $existing->update($fields) : $application->assignments()->create($fields + ['stage' => 'concept', 'reviewer_id' => $user->id]);

                $this->tell($user, 'seed_review', 'Review request: ' . $application->reference,
                    'GMU has asked you to review ' . ($application->call->form()->scored('concept') ? 'and mark ' : '') . 'an internal grant concept note as Reviewer ' . $label . '. ' . $this->timeGiven($ends) . ' If you cannot review it, say so on the review page so GMU can ask someone else.', $application);
            }

            $application->status = SeedGrant::CONCEPT_REVIEW;
            $application->save();
            $application->unsetRelation('assignments');
            $application->unsetRelation('rounds');
        });
    }

    /** The reviewer's time, as every message to them says it. */
    private function timeGiven(Carbon $ends): string
    {
        return 'You have ' . self::REVIEW_HOURS . ' hours, until ' . $ends->format('j M Y H:i') . ' EAT. After that it goes back to GMU for another reviewer.';
    }

    /**
     * Take back concept notes whose reviewer's 48 hours ran out before they
     * submitted: the slot is free for GMU to pick someone else, and both are told.
     * Runs every minute, and before a review or a submission is opened, so what
     * anyone sees is right even if the scheduler is late. A submitted review stays.
     * What the reviewer had marked is kept, and is there if GMU sends it to them again.
     *
     * @param  array<string, mixed>  $where  to check one assignment, reviewer or application only
     */
    public function releaseOverdue(array $where = []): int
    {
        $over = SeedReviewerAssignment::where($where)->where('stage', 'concept')->active()->where('due_at', '<=', now())
            ->whereHas('application', fn ($q) => $q->where('status', SeedGrant::CONCEPT_REVIEW))->pluck('id');

        return $over->filter(fn ($id) => DB::transaction(function () use ($id) {
            // Locked and read again, so a review submitted in the same moment is never lost.
            $assignment = SeedReviewerAssignment::whereKey($id)->lockForUpdate()->first();
            $application = $assignment?->application;
            $round = $application?->openRound('concept')?->load('reviews');
            if (! $round || $assignment->removed_at || ! $assignment->timeIsUp() || $assignment->submittedIn($round)) {
                return false;
            }

            $assignment->update(['removed_at' => now(), 'released_at' => now()]);
            $application->unsetRelation('assignments');
            $ended = $assignment->due_at->format('j M Y H:i') . ' EAT';
            $this->tell($assignment->reviewer, 'seed_review_withdrawn', 'Your review time ended: ' . $application->reference,
                'Your ' . self::REVIEW_HOURS . ' hours to review this concept note ended at ' . $ended . ', so it has gone back to GMU for another reviewer. There is nothing more for you to do on it.', $application);
            $this->tell($this->gmu(), 'seed_conflict', 'Pick a new Reviewer ' . $assignment->label . ' for ' . $application->reference,
                $assignment->reviewer->name . ' did not submit within ' . self::REVIEW_HOURS . ' hours. Their time ended at ' . $ended . ' and the note was taken back. Pick someone else as Reviewer ' . $assignment->label . '.', $application);

            return true;
        }))->count();
    }

    /** Why this person may not review this concept note, or null if they may. */
    public function cannotReview(User $user, SeedApplication $application): ?string
    {
        return match (true) {
            $user->id === $application->pi_id => 'nobody reviews their own application.',
            ! $user->is_active => 'the account is deactivated.',
            ! $user->is_reviewer => 'they do not have the Reviewer role. Give it on People and roles.',
            default => $this->reviewerExclusion($user, $application),
        };
    }

    /**
     * What GMU should cross-check before this person reviews this note: their
     * name matches the mentor or a co-investigator typed in it (owner, 15 Dec
     * 2026). Only this note counts, not the others in the call (owner, 21 Dec
     * 2026). Names are typed, so this warns and never blocks.
     *
     * @return array{tone: string, text: string}|null
     */
    public function nameFlag(User $user, SeedApplication $application): ?array
    {
        $match = NameCheck::match($user->name, NameCheck::peopleIn($application));

        return $match ? ['tone' => $match['tone'], 'text' => $this->nameFlagText($match)] : null;
    }

    private function nameFlagText(array $match): string
    {
        $who = 'the ' . $match['who'] . ' in this note: ' . Str::limit($match['name'], 80);

        return $match['tone'] === NameCheck::LIKELY
            ? 'Likely the same person as ' . $who . '.'
            : 'Shares “' . $match['shared'] . '” with ' . $who . '. Check it isn’t the same person.';
    }

    /**
     * Reviewers whose name matches someone the applicant named only in this
     * revision, as a sentence for GMU, or an empty string. The new match is
     * kept on the assignment.
     */
    private function newNameMatches(SeedApplication $application, SeedReviewRound $before): string
    {
        $was = $before->snapshot['people'] ?? null;
        $found = [];
        foreach ($application->assignments()->where('stage', 'concept')->active()->with('reviewer')->orderBy('label')->get() as $assignment) {
            $now = $assignment->reviewer ? NameCheck::match($assignment->reviewer->name, NameCheck::peopleIn($application)) : null;
            if (! $now) {
                continue;
            }
            // Rounds sent before the names were kept: go by the warning GMU saw then.
            $known = $was === null
                ? $assignment->name_warning !== null
                : NameCheck::match($assignment->reviewer->name, NameCheck::people($was['mentor'] ?? null, $was['co_investigators'] ?? null)) == $now;
            if ($known) {
                continue;
            }
            $assignment->update(['name_warning' => $this->nameFlagText($now)]);
            $found[] = 'Reviewer ' . $assignment->label . ' (' . $assignment->reviewer->name . ') '
                . ($now['tone'] === NameCheck::LIKELY ? 'is likely the same person as' : 'shares a name with')
                . ' the ' . $now['who'] . ' now named in it: ' . Str::limit($now['name'], 80) . '.';
        }

        return $found ? ' Check this first: ' . implode(' ', $found) . ' You can withdraw a reviewer and pick someone else.' : '';
    }

    /** GMU withdraws a concept-note reviewer who has not submitted; they are told, and the slot is free for someone else. */
    public function withdrawReviewer(SeedReviewerAssignment $assignment, User $by): void
    {
        $application = $assignment->application;
        $round = $application->openRound('concept');
        if ($assignment->stage !== 'concept' || $assignment->removed_at || ! $round || $application->status !== SeedGrant::CONCEPT_REVIEW) {
            $this->fail('reviewers', 'Only a reviewer of a concept note under review can be withdrawn.');
        }
        if ($assignment->submittedIn($round->load('reviews'))) {
            $this->fail('reviewers', 'Reviewer ' . $assignment->label . ' has already submitted. A submitted review stays.');
        }

        $assignment->update(['removed_at' => now()]);
        $this->tell($assignment->reviewer, 'seed_review_withdrawn', 'Review withdrawn: ' . $application->reference,
            'GMU has withdrawn its request for you to review this concept note. There is nothing more for you to do on it.', $application);
    }

    /** The reviewer says they cannot review it; GMU is told at once so it can pick someone else. */
    public function declineReview(SeedReviewerAssignment $assignment, ?string $note): void
    {
        $application = $assignment->application;
        $round = $application->openRound($assignment->stage);
        if ($assignment->stage !== 'concept' || $assignment->removed_at || ! $round) {
            $this->fail('review', 'This review is no longer open.');
        }
        if ($assignment->submittedIn($round->load('reviews'))) {
            $this->fail('review', 'You have already submitted this review.');
        }

        $assignment->update(['removed_at' => now(), 'declined_at' => now(), 'decline_note' => filled($note) ? trim($note) : null]);
        $application->unsetRelation('assignments');
        $this->tell($this->gmu(), 'seed_conflict', 'Reviewer ' . $assignment->label . ' cannot review ' . $application->reference,
            $assignment->reviewer->name . ' cannot review this concept note' . (filled($note) ? ': “' . trim($note) . '”' : '.') . ' Pick someone else as Reviewer ' . $assignment->label . '.', $application);
    }

    /**
     * Both concept-note reviews of this round, by slot, once Reviewer A and
     * Reviewer B have each submitted; null until then.
     *
     * @return array<string, SeedReview>|null
     */
    public function conceptReviewsIn(SeedApplication $application, SeedReviewRound $round): ?array
    {
        $round->loadMissing('reviews');
        $in = [];
        foreach ($this->conceptSlots($application) as $label => $assignment) {
            if (! $assignment || ! ($review = $assignment->submittedIn($round))) {
                return null;
            }
            $in[$label] = $review;
        }

        return $in;
    }

    /**
     * After a concept-note review is submitted: when both are in, GMU decides, with the
     * ranking in view. Reviewers mark and comment; they no longer recommend, so nothing goes
     * back to the applicant on its own (the owner, 21 Dec 2026).
     */
    private function conceptReviewSubmitted(SeedApplication $application, SeedReviewRound $round): void
    {
        if (! $this->conceptReviewsIn($application, $round->fresh())) {
            return;
        }

        $form = $application->call->form();
        $means = $form->scored('concept') ? $application->load('rounds.reviews')->meanScores('concept') : null;
        $mean = $means ? ' Its mean score is ' . SeedGrant::trimNumber($means['total']) . ' out of ' . SeedGrant::trimNumber($form->maxTotal('concept')) . '.' : '';
        $this->tell($this->gmu(), 'seed_reviews_in', 'Both reviews in: ' . $application->reference,
            ($means ? 'Both reviewers have marked it.' : 'Both reviewers have commented on it.') . $mean . ' The concept note is ready for your decision.'
            . ($form->gmuCriterion() && $application->development_mark === null ? ' Mark mentorship too, so that it can be ranked.' : ''), $application);
    }

    /** GMU sends the application to its reviewers: round 1 of the current stage. */
    public function startReview(SeedApplication $application, ?string $dueAt = null): SeedReviewRound
    {
        $stage = $application->stage();
        $this->assertStatus($application, [SeedGrant::PROPOSAL_SUBMITTED]);

        if ($application->activeAssignments($stage)->count() < self::MIN_REVIEWERS) {
            $this->fail('reviewers', 'Assign at least ' . self::MIN_REVIEWERS . ' reviewers first.');
        }

        $due = $dueAt ? Carbon::parse($dueAt) : now()->addDays(self::REVIEW_DAYS);
        if ($due->isPast()) {
            $this->fail('due_at', 'The review due date must be in the future.');
        }

        return DB::transaction(function () use ($application, $stage, $due) {
            $round = $application->rounds()->create(['stage' => $stage, 'number' => 1, 'due_at' => $due->toDateString(), 'snapshot' => $this->snapshot($application, $stage)]);

            $application->status = $stage === 'concept' ? SeedGrant::CONCEPT_REVIEW : SeedGrant::PROPOSAL_REVIEW;
            $application->save();
            $application->unsetRelation('rounds');

            $this->tell($this->reviewers($application, $stage), 'seed_review', 'Review open: ' . $application->reference,
                'Round 1 is open. Please submit your review by ' . $due->format('j M Y') . '.', $application);

            return $round;
        });
    }

    /**
     * GMU's own mark on a concept note, for applicant development and mentorship. It waits for no
     * review, and no review or decision waits for it. Nobody is told; the audit register keeps every change.
     */
    public function markDevelopment(SeedApplication $application, User $by, float $mark, ?string $note): void
    {
        DB::transaction(function () use ($application, $by, $mark, $note) {
            $now = SeedApplication::with('call')->lockForUpdate()->findOrFail($application->id);
            $criterion = $now->call->form()->gmuCriterion();
            if (! $criterion || ! $now->canMarkDevelopment()) {
                $this->fail('development_mark', $criterion && $now->development_mark !== null
                    ? 'This concept note is decided, so its mentorship mark can no longer change.' : 'Mentorship is not marked on this application.');
            }
            if ($mark < 0 || $mark > $criterion[2] || fmod($mark * 2, 1.0) !== 0.0) {
                $this->fail('development_mark', 'Give a mark from 0 to ' . SeedGrant::trimNumber($criterion[2]) . ', in halves.');
            }
            $now->forceFill(['development_mark' => $mark, 'development_note' => filled($note) ? trim($note) : null,
                'development_marked_by' => $by->id, 'development_marked_at' => now()])->save();
        });
        $application->refresh();
    }

    /**
     * GMU decides a round: revise (back to the applicant), advance (shortlist
     * or recommend) or decline. On a concept note the decision is only held: GMU can
     * change it, and the applicant hears nothing, until the results are released.
     */
    public function decide(SeedApplication $application, User $by, string $decision, ?string $note, ?string $responseDue = null): void
    {
        $round = $application->openRound();
        if (! $round) {
            $this->fail('decision', 'There is no open review round to decide.');
        }
        if (! array_key_exists($decision, SeedReviewRound::DECISIONS)) {
            $this->fail('decision', 'Choose revise, advance or decline.');
        }
        $stage = $round->stage;
        // A concept note is shortlisted or not; it is never sent back for revision (the owner, 22 Dec 2026).
        if ($stage === 'concept' && $decision === 'revise') {
            $this->fail('decision', 'A concept note is shortlisted or not shortlisted; it is not sent back for revision.');
        }
        if ($stage === 'concept' && ! $this->conceptReviewsIn($application, $round)) {
            $this->fail('decision', 'Wait until Reviewer A and Reviewer B have both submitted.');
        }
        if ($round->reviews()->whereNotNull('submitted_at')->doesntExist()) {
            $this->fail('decision', 'Wait for at least one submitted review.');
        }

        if ($stage === 'concept') {
            $application->forceFill(['shortlist_choice' => $decision, 'shortlist_note' => filled($note) ? trim($note) : null,
                'shortlist_by' => $by->id, 'shortlist_at' => now()])->save();

            return;
        }

        if ($decision === 'advance' && ! $application->meetsThreshold()) {
            $form = $application->call->form();
            $mins = collect($form->minimums())->map(fn ($min, $key) => SeedGrant::trimNumber($min) . ' for ' . mb_strtolower($form->criteria()[$key][0]))->implode(', ');
            $this->fail('decision', 'Below the funding threshold: a proposal needs at least ' . SeedGrant::trimNumber($form->passMark()) . ' overall'
                . ($mins !== '' ? ' and ' . $mins : '') . '.');
        }
        if ($decision === 'revise' && blank($note)) {
            $this->fail('decision_note', 'Tell the applicant what to revise.');
        }

        $responseBy = $decision === 'revise'
            ? ($responseDue ? Carbon::parse($responseDue) : now()->addDays(self::RESPONSE_DAYS))
            : null;

        $round->update([
            'decision'        => $decision,
            'decision_note'   => $note,
            'response_due_at' => $responseBy?->toDateString(),
            'decided_by'      => $by->id,
            'decided_at'      => now(),
        ]);

        $application->status = match ($decision) {
            'revise'  => SeedGrant::PROPOSAL_REVISION,
            'advance' => SeedGrant::RECOMMENDED,
            'decline' => SeedGrant::NOT_RECOMMENDED,
        };
        $application->save();

        [$title, $message] = match ($application->status) {
            SeedGrant::PROPOSAL_REVISION => [
                'Reviewers asked you to revise ' . $application->reference,
                'Read the reviewers’ comments and respond by ' . $responseBy->format('j M Y') . '.'],
            SeedGrant::RECOMMENDED => [
                'Recommended for funding: ' . $application->reference,
                'The review panel recommends your proposal. It now goes for institutional approval.'],
            default => [
                'Decision on ' . $application->reference,
                'Your full proposal was not taken forward.' . ($note ? ' ' . $note : '')],
        };
        $this->tell($application->pi, 'seed_decision', $title, $message, $application);
    }

    /**
     * Release a call's concept note results (the owner, 22 Dec 2026): every applicant hears at the
     * same time, the shortlisted ones with the day their full proposal is due, which GMU sets here.
     * GMU picks who is shortlisted; every other reviewed note is not.
     * The DRCP and the Director General get a copy of the list, for information: nothing waits for them.
     *
     * @return array{in: int, out: int}  how many were told each
     */
    public function releaseShortlist(SeedCall $call, User $by, ?string $deadline): array
    {
        return DB::transaction(function () use ($call, $by, $deadline) {
            $call = SeedCall::lockForUpdate()->findOrFail($call->id);
            $list = Shortlist::of($call);
            if ($list->hasOwnOf($by)) {
                $this->fail('release', 'Your own concept note is in this call, so someone else in GMU has to release the results.');
            }
            if ($why = $list->blocked()) {
                $this->fail('release', $why);
            }

            $before = $call->proposal_deadline;
            if ($list->in->isNotEmpty()) {
                if (blank($deadline)) {
                    $this->fail('proposal_deadline', 'Set the day full proposals are due. The shortlisted applicants are told this date.');
                }
                $due = Carbon::parse($deadline)->startOfDay();
                if (! $due->isAfter(today())) {
                    $this->fail('proposal_deadline', 'Choose a day after today.');
                }
                $call->proposal_deadline = $due;
            }
            $call->forceFill(['shortlist_released_at' => now(), 'shortlist_released_by' => $by->id])->save();

            $counts = $list->counts();   // before any of them is settled
            // Reviewed and not picked: not shortlisted, by whoever releases the results.
            $list->rest->each(fn (SeedApplication $a) => $a->forceFill(['shortlist_choice' => 'decline', 'shortlist_note' => null,
                'shortlist_by' => $by->id, 'shortlist_at' => now()])->save());
            $list->held()->each(fn (SeedApplication $a) => $this->releaseResult($a, $counts));

            // Anyone shortlisted on an earlier release and still writing hears if their date moved.
            if ($before && $call->proposal_deadline && ! $before->isSameDay($call->proposal_deadline)) {
                foreach ($list->through->where('status', SeedGrant::SHORTLISTED) as $a) {
                    $this->tell($a->pi, 'seed_reminder', 'Your full proposal is now due ' . $call->proposal_deadline->format('j M Y') . ': ' . $a->reference,
                        'GMU has changed the day full proposals are due, from ' . $before->format('j M Y') . ' to the end of ' . $call->proposal_deadline->format('j M Y') . '.', $a);
                }
            }

            [$in, $out] = [$list->in->count(), $list->declining()->count()];
            $leaders = $this->leadership();
            $title = $in ? $in . ' concept ' . str('note')->plural($in) . ' shortlisted: ' . $call->title : 'No concept note shortlisted: ' . $call->title;
            $message = 'This is a copy for your information; nothing is needed from you. GMU released the concept note results on ' . now()->format('j M Y') . ': '
                . $in . ' shortlisted and ' . $out . ' not shortlisted.'
                . ($in ? "\n\n" . 'The full proposal stage has started. ' . ($in === 1 ? 'The shortlisted applicant has' : 'The shortlisted applicants have') . ' until the end of ' . $call->proposal_deadline->format('j M Y') . ' to submit. Proposals that are recommended after review come to you for approval.' : '');
            $this->notifier->send($leaders, 'seed_shortlist', $title, $message, $call);
            $this->email($leaders, 'seed_shortlist', $title, $message, $call);

            return ['in' => $in, 'out' => $out];
        });
    }

    /** Give one concept note the result GMU holds for it, and tell its applicant. Results go out call by call: releaseShortlist(). */
    public function releaseResult(SeedApplication $application, ?array $counts = null): void
    {
        $round = $application->openRound('concept');
        if (! ($choice = $application->heldResult()) || ! $round || ! $this->conceptReviewsIn($application, $round)) {
            $this->fail('release', $application->reference . ' has no decision to release.');
        }

        $note = $application->shortlist_note;
        $round->update(['decision' => $choice, 'decision_note' => $note, 'decided_by' => $application->shortlist_by, 'decided_at' => now()]);
        $application->forceFill(['status' => $choice === 'advance' ? SeedGrant::SHORTLISTED : SeedGrant::CONCEPT_DECLINED])->save();

        [$title, $paragraphs] = ResultLetter::for($application, $choice, $note, $application->call->proposal_deadline?->format('j M Y') ?? 'the day GMU sets', $counts);
        $this->tell($application->pi, 'seed_decision', $title, implode("\n\n", $paragraphs), $application);
    }

    // ── Reviewers ───────────────────────────────────────────────────────────

    public function declareInterest(SeedReviewerAssignment $assignment, bool $conflict, ?string $note): void
    {
        if ($assignment->coi_status !== 'pending' || $assignment->removed_at) {
            $this->fail('coi', 'You have already made a declaration for this review.');
        }
        if ($conflict && blank($note)) {
            $this->fail('coi_note', 'Describe the conflict so GMU can reassign the review.');
        }

        $assignment->update(['coi_status' => $conflict ? 'conflict' : 'none', 'coi_note' => $note, 'coi_declared_at' => now()]);

        if ($conflict) {
            $this->tell($this->gmu(), 'seed_conflict', 'Conflict declared on ' . $assignment->application->reference,
                $assignment->reviewer->name . ' declared a conflict of interest and will not review it. Assign another reviewer.', $assignment->application);
        }
    }

    /**
     * Save or submit a review in the open round.
     *
     * @param  array{recommendation?:?string, comments?:?string, confidential_note?:?string, scores?:array, marks?:array}  $data
     */
    public function saveReview(SeedReviewerAssignment $assignment, array $data, bool $submit): SeedReview
    {
        if ($assignment->removed_at) {
            $this->fail('review', 'This review is no longer with you.');
        }
        if (! $assignment->canReview()) {
            $this->fail('review', 'Declare your interests before reviewing.');
        }

        $application = $assignment->application;
        $round = $application->openRound($assignment->stage);
        if (! $round) {
            $this->fail('review', 'This review round is closed.');
        }

        $review = SeedReview::firstOrNew(['seed_review_round_id' => $round->id, 'seed_reviewer_assignment_id' => $assignment->id]);
        if ($review->isSubmitted()) {
            $this->fail('review', 'You have already submitted this review.');
        }

        $review->fill([
            // Only a full proposal's reviewers recommend; a concept note is ranked on its marks.
            'recommendation'    => $assignment->stage === 'concept' ? null : ($data['recommendation'] ?? null),
            'comments'          => $data['comments'] ?? null,
            'confidential_note' => $data['confidential_note'] ?? null,
        ]);

        // Both stages are scored on the call's criteria. A full proposal's criteria are scored
        // directly; a concept note's answers are marked, and the marks add up by criterion.
        $form = $application->call->form();
        $half = fn ($value, float $max) => $value === null || $value === '' ? null : max(0, min($max, round((float) $value * 2) / 2));
        $scores = [];
        if ($assignment->stage === 'concept') {
            $questions = $form->conceptQuestions();
            $marks = [];
            foreach ($questions as $key => $q) {
                $marks[$key] = $half($data['marks'][$key] ?? null, $q['max']);
            }
            $review->question_scores = $marks;
            foreach (array_keys($form->criteria('concept')) as $criterion) {
                $mine = array_intersect_key($marks, array_filter($questions, fn ($q) => $q['criterion'] === $criterion));
                $scores[$criterion] = in_array(null, $mine, true) ? null : array_sum($mine);
            }
        } else {
            foreach ($form->criteria('proposal') as $key => [, , $max]) {
                $scores[$key] = $half($data['scores'][$key] ?? null, $max);
            }
        }
        $review->scores = $scores;
        $review->total = in_array(null, $scores, true) ? null : array_sum($scores);

        if ($submit) {
            $missing = [];
            if ($assignment->stage !== 'concept' && ! array_key_exists($review->recommendation, SeedReview::RECOMMENDATIONS)) {
                $missing['recommendation'] = 'Choose a recommendation.';
            }
            if (blank($review->comments)) {
                $missing['comments'] = 'Write comments for the applicant.';
            }
            if ($review->total === null) {
                $missing['scores'] = $assignment->stage === 'concept' ? 'Give every answer a mark.' : 'Score every criterion.';
            }
            if ($missing) {
                throw ValidationException::withMessages($missing);
            }
            $review->submitted_at = now();
        }

        // A concept note's review saves itself as the reviewer works: the audit register keeps
        // the review they submit, not each step on the way.
        $review->round()->associate($round);
        DB::transaction(function () use ($assignment, $review, $submit) {
            // Their time may run out in this very moment: whichever comes first holds.
            if (SeedReviewerAssignment::whereKey($assignment->id)->lockForUpdate()->value('removed_at')) {
                $this->fail('review', 'This review is no longer with you.');
            }
            match (true) {
                $assignment->stage !== 'concept' => $review->save(),
                $submit                          => $review->logWhole()->save(),
                default                          => $review->saveQuietly(),
            };
        });

        if ($submit && $assignment->stage === 'concept') {
            $this->conceptReviewSubmitted($application, $round);
        } elseif ($submit && $this->roundComplete($round)) {
            $this->tell($this->gmu(), 'seed_reviews_in', 'Reviews complete: ' . $application->reference,
                'All reviewers have submitted round ' . $round->number . '. It is ready for your decision.', $application);
        }

        return $review;
    }

    public function roundComplete(SeedReviewRound $round): bool
    {
        // A concept note needs both Reviewer A and Reviewer B, not just whoever is on the panel now.
        if ($round->stage === 'concept') {
            return $this->conceptReviewsIn($round->application, $round) !== null;
        }

        $reviewers = $round->application->assignments()->where('stage', $round->stage)->active()->pluck('id');
        $submitted = $round->reviews()->whereNotNull('submitted_at')->pluck('seed_reviewer_assignment_id');

        return $reviewers->isNotEmpty() && $reviewers->diff($submitted)->isEmpty();
    }

    // ── Approval: GMU, then DRCP, then the Director General ─────────────────

    public function approve(SeedApplication $application, User $by, string $level, string $decision, ?string $note): void
    {
        $expected = ['gmu' => SeedGrant::RECOMMENDED, 'drcp' => SeedGrant::WITH_DRCP, 'dg' => SeedGrant::WITH_DG][$level] ?? null;
        $this->assertStatus($application, [$expected]);

        $chain = $application->call->form()->approvalLevels();
        if (! in_array($level, $chain, true)) {
            $this->fail('decision', 'This call does not need ' . SeedApproval::LEVELS[$level] . ' approval.');
        }
        // Conditions are set by whoever gives the final approval.
        $allowed = $level === end($chain) ? ['approved', 'conditions', 'returned'] : ['approved', 'returned'];
        if (! in_array($decision, $allowed, true)) {
            $this->fail('decision', 'Choose a decision.');
        }
        if ($level === 'gmu' && $decision === 'returned') {
            $this->fail('decision', 'GMU sends recommended proposals on; to change the panel’s recommendation, reopen the review.');
        }
        if (in_array($decision, ['returned', 'conditions'], true) && blank($note)) {
            $this->fail('note', $decision === 'returned' ? 'Give GMU your reason.' : 'Write the conditions.');
        }

        $application->approvals()->create(['level' => $level, 'decision' => $decision, 'note' => $note, 'decided_by' => $by->id]);
        $next = $application->call->form()->nextApprovalLevel($level);

        if ($decision === 'returned') {
            $application->status = SeedGrant::RECOMMENDED;
            $application->save();
            $this->tell($this->gmu(), 'seed_returned', SeedApproval::LEVELS[$level] . ' returned ' . $application->reference, (string) $note, $application);

            return;
        }

        $application->status = match ($next) {
            'drcp'  => SeedGrant::WITH_DRCP,
            'dg'    => SeedGrant::WITH_DG,
            default => SeedGrant::APPROVED,
        };

        if ($next === null) {
            $application->approved_amount = $application->budgetTotal('proposal');
            $application->approval_conditions = $decision === 'conditions' ? $note : null;
        }
        $application->save();

        match ($next) {
            'drcp'  => $this->tell($this->usersWithRole('drcp'), 'seed_approval', 'For DRCP clearance: ' . $application->reference,
                         'GMU has sent a recommended application for your clearance.', $application),
            'dg'    => $this->tell($this->usersWithRole('dg'), 'seed_approval', 'For your approval: ' . $application->reference,
                         ($level === 'drcp' ? 'Cleared by DRCP.' : 'Signed off by GMU.') . ' Awaiting the Director General’s decision.', $application),
            default => $this->tell(collect([$application->pi])->merge($this->gmu()), 'seed_approved', 'Approved: ' . $application->reference,
                         'The ' . SeedApproval::LEVELS[$level] . ' approved the application. GMU will issue the grant agreement.', $application),
        };
    }

    // ── Grant agreement ─────────────────────────────────────────────────────

    public function issueAgreement(SeedApplication $application): void
    {
        $this->assertStatus($application, [SeedGrant::APPROVED]);

        $application->status = SeedGrant::AGREEMENT_ISSUED;
        $application->agreement_issued_at = now();
        // The call's study length can change later; the agreement keeps the one it was issued with.
        $application->agreement_duration_months = $application->call->duration_months;
        $application->save();

        $this->tell($application->pi, 'seed_agreement', 'Your grant agreement is ready',
            'Read and accept the agreement for ' . $application->reference . ' online.', $application);
    }

    public function acceptAgreement(SeedApplication $application): void
    {
        $this->assertStatus($application, [SeedGrant::AGREEMENT_ISSUED]);

        $application->status = SeedGrant::AGREEMENT_ACCEPTED;
        $application->agreement_accepted_at = now();
        $application->save();

        $this->tell($this->gmu(), 'seed_agreement', 'Agreement accepted: ' . $application->reference,
            $application->pi->name . ' accepted the grant agreement. Collect the signatures and upload the signed copy.', $application);
    }

    public function recordSignedAgreement(SeedApplication $application, string $path, string $name): void
    {
        $this->assertStatus($application, [SeedGrant::AGREEMENT_ACCEPTED, SeedGrant::AWARDED]);

        $application->signed_agreement_path = $path;
        $application->signed_agreement_name = $name;
        $application->signed_agreement_uploaded_at = now();
        $application->status = SeedGrant::AWARDED;
        $application->save();

        $this->tell($application->pi, 'seed_agreement', 'Signed agreement on file: ' . $application->reference,
            'The fully signed grant agreement is now in the portal.', $application);
    }

    // ── Checks ──────────────────────────────────────────────────────────────

    /** The call's rules on the lead applicant (its years-at-NIMR limit, when switched on). */
    public function eligibilityProblems(User $pi, ?SeedCall $call = null): array
    {
        $years = ($call ?? SeedCall::current())?->form()->serviceYears();
        $problems = [];
        if ($pi->isOnlySystemAdmin()) {
            return ['A System administrator account cannot apply. Ask for the Staff role to apply.'];
        }
        if (! $pi->employment_type) {
            $problems[] = 'Your employment type is not recorded.';
        }
        if ($years !== null) {
            if (! $pi->first_appointment_date) {
                $problems[] = 'Your date of first appointment at NIMR is not recorded.';
            } elseif (! $pi->withinServiceLimit($years)) {
                $problems[] = "Lead applicants must have served at NIMR for under {$years} years.";
            }
        }

        return $problems;
    }

    /** What still stops a stage from being submitted, keyed by field. */
    public function completenessProblems(SeedApplication $application, string $stage): array
    {
        $application->loadMissing(['budgetItems', 'documents', 'call']);
        $call = $application->call;
        $form = $call->form();
        $problems = [];

        if ($stage === 'concept') {
            // Section A, as this call asks for it.
            $titleWords = SeedGrant::wordCount($application->title);
            if ($titleWords === 0) {
                $problems['title'] = 'Give the project a title.';
            } elseif ($titleWords > $form->titleWords()) {
                $problems['title'] = "The title is {$titleWords} words; the limit is " . $form->titleWords() . '.';
            }

            if ($prior = $form->priorGrant()) {
                $usd = 'USD ' . number_format($prior['usd']);
                $answer = $application->priorLargeGrant();
                if ($answer === null) {
                    $problems['prior_grant'] = "Say whether you have held a research grant above {$usd} as Principal Investigator.";
                } elseif ($answer === 'yes') {
                    // Disclosed for GMU's information; it does not stop the application.
                    $details = $application->conceptField('prior_grant_details');
                    if (blank($details)) {
                        $problems['prior_grant_details'] = 'Give the grant’s title, funding organisation and amount awarded.';
                    } else {
                        $this->checkWords($problems, 'prior_grant_details', 'The earlier grant', $details, $prior['words']);
                    }
                }
            }

            if (($mentorWords = $form->mentorWords()) !== null) {
                foreach (['mentor_name' => 'name', 'mentor_designation' => 'designation', 'mentor_centre' => 'NIMR centre or section', 'mentor_suitability' => 'relevant expertise'] as $field => $label) {
                    if (blank($application->{$field})) {
                        $problems[$field] = 'Give your mentor’s ' . $label . '.';
                    }
                }
                $this->checkWords($problems, 'mentor_suitability', 'The mentor’s expertise', $application->mentor_suitability, $mentorWords);
            }
            if (($coWords = $form->coInvestigatorWords()) !== null) {
                $this->checkWords($problems, 'co_investigators', 'Co-investigators', $application->conceptField('co_investigators'), $coWords);
            }

            // Tick-box questions (7 and 8, when the call asks them).
            foreach ($form->choices() as $key => $choice) {
                if ($application->choice($key) === null) {
                    $problems["choices.{$key}"] = $form->sections('concept')[$key][0] . ': answer the question.';
                }
            }

            // Section E: every declaration the call asks for.
            if (count(array_intersect(array_keys($form->declarations()), $application->declarations())) < count($form->declarations())) {
                $problems['declarations'] = 'Tick every statement in the applicant declaration.';
            }
        }

        foreach ($form->sections($stage) as $key => [$heading, , $limit]) {
            $words = SeedGrant::wordCount($application->sectionText($stage, $key));
            $required = $stage !== 'concept' || $form->sectionRequired($key, $application->choice($key));
            if ($words === 0 && $required) {
                $problems["{$stage}.{$key}"] = $heading . ': this section is empty.';
            } elseif ($words > $limit) {
                $problems["{$stage}.{$key}"] = $heading . ": {$words} words, over the {$limit}-word limit.";
            }
        }

        $total = $application->budgetTotal($stage);
        if ($application->budgetLines($stage)->isEmpty()) {
            $problems['budget'] = 'Add your budget.';
        } elseif ($total < $call->min_amount || $total > $call->max_amount) {
            $problems['budget'] = sprintf('The budget must be between %s and %s; it is %s.',
                SeedGrant::tzs($call->min_amount), SeedGrant::tzs($call->max_amount), SeedGrant::tzs($total));
        }

        if ($stage === 'proposal') {
            if ($application->budgetLines('proposal')->contains(fn ($l) => ! array_key_exists((string) $l->category, SeedGrant::BUDGET_CATEGORIES))) {
                $problems['budget_category'] = 'Put every budget line under personnel, equipment, research or indirect costs.';
            }
            $equipment = $application->budgetByCategory()['equipment'];
            $cap = $form->equipmentCap();
            if ($cap !== null && $total > 0 && $equipment > $total * $cap / 100) {
                $problems['budget_equipment'] = sprintf('Equipment is %.1f%% of the budget; the limit is %d%%.', $equipment / $total * 100, $cap);
            }
            foreach ($form->documents() as $kind => [$label, $required]) {
                if ($required && $application->documents->where('kind', $kind)->isEmpty()) {
                    $problems["document_{$kind}"] = 'Upload the ' . mb_strtolower($label) . '.';
                }
            }
        }

        return $problems;
    }

    private function checkWords(array &$problems, string $field, string $label, ?string $text, int $limit): void
    {
        $words = SeedGrant::wordCount($text);
        if ($words > $limit) {
            $problems[$field] = "{$label}: {$words} words, over the {$limit}-word limit.";
        }
    }

    private function assertEligible(User $pi, ?SeedCall $call = null): void
    {
        if ($problems = $this->eligibilityProblems($pi, $call)) {
            throw ValidationException::withMessages(['eligibility' => $problems]);
        }
    }

    private function assertComplete(SeedApplication $application, string $stage): void
    {
        if ($problems = $this->completenessProblems($application, $stage)) {
            throw ValidationException::withMessages($problems);
        }
    }

    private function assertStatus(SeedApplication $application, array $allowed): void
    {
        if (! in_array($application->status, $allowed, true)) {
            $this->fail('status', 'This cannot be done while the application is “' . $application->statusLabel() . '”.');
        }
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private function amount(mixed $value): int
    {
        return max(0, (int) preg_replace('/[^0-9]/', '', (string) $value));
    }

    // ── Calls ───────────────────────────────────────────────────────────────

    /**
     * A call has just opened: tell the staff who could lead an application.
     * GMU and the approvers run the call, so they are left out, and so is
     * anyone the call's years-at-NIMR limit rules out. Staff with no
     * appointment date on file are told: the call page explains who may apply.
     *
     * @return int how many people were told
     */
    public function announceCall(SeedCall $call): int
    {
        $years = $call->form()->serviceYears();
        $staff = User::where('is_active', true)
            ->whereDoesntHave('role', fn ($q) => $q->whereIn('name', ['coordinator', 'planning_officer', 'drcp', 'dg', \App\Models\Role::ADMIN]))
            ->get()
            ->filter(fn (User $user) => $years === null || ! $user->first_appointment_date || $user->withinServiceLimit($years))
            ->values();

        $title = 'New call open: ' . $call->title;
        $message = 'GMU has opened the ' . $call->fiscal_year . ' call.'
            . ($call->concept_deadline ? ' Concept notes are due by the end of ' . $call->concept_deadline->format('j M Y') . '.' : '')
            . ' Read the call to see who may apply, and start your concept note in the portal.';

        $this->notifier->send($staff, 'seed_call', $title, $message, $call);
        $this->email($staff, 'seed_call', $title, $message, $call);

        return $staff->count();
    }

    /**
     * Reopen concept notes for a few minutes after the deadline, for latecomers who
     * asked GMU. The window closes by itself. Everyone with an unsubmitted draft in
     * the call is told, so each has the same chance, not only the person who asked.
     *
     * @return int how many people were told
     */
    public function reopenConceptNotes(SeedCall $call, int $minutes): int
    {
        if ($call->status !== 'open') {
            $this->fail('minutes', 'Only an open call can take late concept notes.');
        }
        if (! $call->conceptDeadlinePassed()) {
            $this->fail('minutes', 'Concept notes are still open: the deadline is the end of ' . $call->concept_deadline?->format('j M Y') . '.');
        }
        if (! in_array($minutes, SeedCall::LATE_WINDOW_MINUTES, true)) {
            $this->fail('minutes', 'Choose how long to reopen concept notes for.');
        }

        $call->update(['concept_reopened_until' => now()->addMinutes($minutes)]);

        $drafts = SeedApplication::with('pi')->where('seed_call_id', $call->id)
            ->where('status', SeedGrant::DRAFT)->whereNull('screened_at')->get();
        $until = $call->concept_reopened_until->format('H:i');
        foreach ($drafts as $application) {
            $this->tell($application->pi, 'seed_reopened', 'Concept notes reopened until ' . $until . ' today',
                'GMU has reopened the ' . $call->title . ' for late concept notes until ' . $until . ' today (' . $call->concept_reopened_until->format('j M Y')
                . ', East Africa Time). Your draft ' . $application->reference . ' has not been submitted. Submit it before then; after ' . $until . ' it locks again.', $application);
        }

        return $drafts->count();
    }

    /** Close a late window before its time is up. */
    public function closeLateWindow(SeedCall $call): void
    {
        if ($call->lateWindowOpen()) {
            $call->update(['concept_reopened_until' => now()]);
        }
    }

    // ── Who is told ─────────────────────────────────────────────────────────

    /**
     * Tell people in the portal and by email. The portal notification is the
     * record and is written straight away; the emails follow (see email()).
     */
    public function tell(mixed $recipients, string $type, string $title, string $message, SeedApplication $application): void
    {
        $this->notifier->send($recipients, $type, $title, $message, $application);
        $this->email($recipients, $type, $title, $message, $application);
    }

    /**
     * Email each person the same headline and body as their notification.
     *
     * On a web request the emails go once the page has been sent back, so a
     * step that tells all of GMU or every reviewer doesn't keep the person
     * who clicked waiting on the mail server. Commands and tests send them
     * straight away. A failure is logged and never undoes the step. The
     * button opens the same page as the notification's (NotificationLook).
     */
    private function email(mixed $recipients, string $type, string $title, string $message, SeedApplication|SeedCall $subject): void
    {
        $mails = [];
        foreach ($recipients instanceof User ? [$recipients] : $recipients as $user) {
            if ($user instanceof User && $user->is_active && filled($user->email)) {
                $mails[] = [$user, SeedGrantNotice::for($user, $type, $title, $message, $subject)];
            }
        }
        if (! $mails) {
            return;
        }

        $send = function () use ($mails, $type) {
            @set_time_limit(0);   // a whole call's results can be dozens of emails
            foreach ($mails as [$user, $mail]) {
                try {
                    Mail::to($user->email)->send($mail);
                } catch (Throwable $e) {
                    Log::warning('Internal grant email not sent', ['type' => $type, 'user_id' => $user->id, 'reason' => $e->getMessage()]);
                }
            }
        };

        app()->runningInConsole() ? $send() : app()->terminating($send);
    }

    /** GMU staff who run the call. */
    public function gmu()
    {
        return $this->usersWithRole(['coordinator', 'planning_officer']);
    }

    /** The DRCP and the Director General. */
    public function leadership()
    {
        return $this->usersWithRole(['drcp', 'dg']);
    }

    private function usersWithRole(string|array $roles)
    {
        return User::where('is_active', true)
            ->holding($roles)
            ->get();
    }

    private function reviewers(SeedApplication $application, string $stage)
    {
        return $application->assignments()->where('stage', $stage)->active()->with('reviewer')->get()->pluck('reviewer');
    }
}
