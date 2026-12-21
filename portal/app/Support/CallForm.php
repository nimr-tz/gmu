<?php

namespace App\Support;

use App\Models\Seed\SeedCall;

/**
 * What one call asks for and how it is judged: the features GMU switched on
 * for it, each with its own settings. Anything a call does not set falls back
 * to the seed grant's rules in App\Support\SeedGrant, so a call with no
 * settings behaves exactly as the FY 2026/27 seed grant.
 *
 * Features (keys in seed_calls.config):
 *   questions.concept.<key> / questions.proposal.<key>  on, limit, heading, question
 *   title_words                                         number
 *   mentor            on, words       co_investigators   on, words
 *   prior_grant       on, usd, words  declarations       on
 *   service_limit     on, years       equipment_cap      on (percent is the call's own column)
 *   documents.<kind>  off | optional | required
 *   criteria.<key>    on, max, min, concept (scored on the concept note too)
 *   pass_mark         number (full proposals only; concept notes are ranked)
 */
final class CallForm
{
    public const DOCUMENT_STATES = ['off' => 'Off', 'optional' => 'Optional', 'required' => 'Required'];

    /** The order of the approval chain; GMU is always first. */
    public const APPROVAL_LEVELS = ['gmu', 'drcp', 'dg'];

    private function __construct(private array $config, private int $equipmentPercent) {}

    public static function for(?SeedCall $call): self
    {
        $own = (array) ($call?->config ?? []);
        $config = array_replace_recursive(self::defaults(), $own);
        // A list the call sets replaces the default list whole: an emptied list stays empty.
        if (isset($own['page']['priorities'])) {
            $config['page']['priorities'] = (array) $own['page']['priorities'];
        }

        return new self($config, (int) ($call?->equipment_cap_percent ?? 20));
    }

    /** The seed grant's rules, as a full set of settings. */
    public static function defaults(): array
    {
        $questions = [];
        foreach (['concept' => SeedGrant::CONCEPT_SECTIONS, 'proposal' => SeedGrant::PROPOSAL_SECTIONS] as $stage => $sections) {
            foreach ($sections as $key => [$heading, $question, $limit]) {
                $questions[$stage][$key] = ['on' => true, 'limit' => $limit, 'heading' => $heading, 'question' => $question];
            }
        }

        $criteria = [];
        foreach (SeedGrant::CRITERIA as $key => [, , $max]) {
            $criteria[$key] = ['on' => true, 'max' => $max, 'min' => $key === 'science' ? $max * SeedGrant::MIN_SCIENCE_SHARE : null,
                'concept' => SeedGrant::CONCEPT_CRITERIA[$key][1] ?? false];
        }

        return [
            'questions'        => $questions,
            'title_words'      => SeedGrant::TITLE_MAX_WORDS,
            'mentor'           => ['on' => true, 'words' => SeedGrant::MENTOR_EXPERTISE_WORDS],
            'co_investigators' => ['on' => true, 'words' => SeedGrant::CO_INVESTIGATORS_WORDS],
            'prior_grant'      => ['on' => true, 'usd' => 10000, 'words' => SeedGrant::PRIOR_GRANT_WORDS],
            'declarations'     => ['on' => true],
            'service_limit'    => ['on' => true, 'years' => 5],
            'equipment_cap'    => ['on' => true],
            'documents'        => array_map(fn ($d) => $d[1] ? 'required' : 'optional', SeedGrant::DOCUMENT_KINDS),
            'criteria'         => $criteria,
            'pass_mark'        => SeedGrant::PASS_TOTAL,
            'approval'         => ['drcp' => true, 'dg' => true],
            // The call page's own words; GMU edits them per call, even once it is open.
            'page'             => [
                'about'            => "To build the research leadership and independence of early-career NIMR scientists. The grant helps you generate preliminary evidence, test implementation strategies, work with health-system partners and build a path to larger competitive funding.\n\nIt does not fund large effectiveness trials, routine service delivery, or descriptive studies without a clear implementation question.",
                'who'              => 'NIMR research scientists, laboratory scientists and health laboratory officers, permanent or contract',
                'priorities_intro' => 'Your study must address an identifiable implementation problem. Innovation is welcome but not required.',
                'priorities'       => ['Primary health care and referral', 'Infectious disease prevention, diagnosis and care', 'Maternal, newborn, child and adolescent health', 'NCDs and mental health', 'Community engagement and health workforce', 'Outbreak preparedness and surveillance', 'Digital health and data use', 'Diagnostics and service-delivery innovation', 'MoH and PO-RALG priorities, Vision 2050'],
            ],
        ];
    }

    // ── The call page ───────────────────────────────────────────────────────

    /** "Why this call exists", as paragraphs. */
    public function aboutParagraphs(): array
    {
        return array_values(array_filter(array_map('trim', preg_split("/\R\s*\R/", (string) ($this->config['page']['about'] ?? '')))));
    }

    /** Who can lead an application, built from the call's own rules. */
    public function eligibilityLines(): array
    {
        $lines = array_filter([trim((string) ($this->config['page']['who'] ?? ''))]);
        if ($years = $this->serviceYears()) {
            $lines[] = 'Under ' . $years . ' years’ service at NIMR';
        }
        if ($this->mentorWords() !== null) {
            $lines[] = 'An experienced NIMR scientist agrees to mentor you';
        }

        return array_values($lines);
    }

    public function prioritiesIntro(): string
    {
        return trim((string) ($this->config['page']['priorities_intro'] ?? ''));
    }

    public function priorities(): array
    {
        return array_values(array_filter(array_map('trim', (array) ($this->config['page']['priorities'] ?? []))));
    }

    public function config(): array
    {
        return $this->config;
    }

    // ── Questions ───────────────────────────────────────────────────────────

    /** Switched-on sections of a stage, in the form's order: key => [heading, question, word limit]. */
    public function sections(string $stage): array
    {
        $out = [];
        foreach ($this->config['questions'][$stage] ?? [] as $key => $q) {
            if (! empty($q['on'])) {
                $out[$key] = [(string) $q['heading'], (string) ($q['question'] ?? ''), (int) $q['limit']];
            }
        }

        return $out;
    }

    /**
     * How a section is pointed to in a review: its code on the call's form (B1, C, D), its
     * name, and the words put into the comments. Keyed as sections(), plus 'budget' at stage 1.
     *
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public function sectionCodes(string $stage): array
    {
        $codes = [];
        foreach ($this->sections($stage) as $key => [$heading]) {
            $codes[$key] = match (true) {
                (bool) preg_match('/^(\d+)\.\s*(.+)$/', $heading, $m) => ['B' . $m[1], $m[2], 'B' . $m[1] . ' ' . $m[2]],
                str_starts_with($heading, 'C.') => ['C', trim(substr($heading, 2)), 'C ' . trim(substr($heading, 2))],
                default => [(string) (count($codes) + 1), $heading, $heading],
            };
        }

        return $codes + ($stage === 'concept' ? ['budget' => ['D', 'Estimated budget', 'D Estimated budget']] : []);
    }

    /** The tick-box questions (7 and 8) this call asks. */
    public function choices(): array
    {
        return array_intersect_key(SeedGrant::CONCEPT_CHOICES, $this->sections('concept'));
    }

    public function sectionRequired(string $key, ?string $answer): bool
    {
        return SeedGrant::sectionRequired($key, $answer);
    }

    public function titleWords(): int
    {
        return (int) $this->config['title_words'];
    }

    // ── Section A ───────────────────────────────────────────────────────────

    /** Word limit for the mentor's expertise, or null when the call names no mentor. */
    public function mentorWords(): ?int
    {
        return $this->on('mentor') ? (int) $this->config['mentor']['words'] : null;
    }

    public function coInvestigatorWords(): ?int
    {
        return $this->on('co_investigators') ? (int) $this->config['co_investigators']['words'] : null;
    }

    /**
     * ['usd' => threshold, 'words' => limit], or null when the call does not ask.
     * The answer is disclosed to GMU; it does not decide eligibility.
     */
    public function priorGrant(): ?array
    {
        return $this->on('prior_grant')
            ? ['usd' => (int) $this->config['prior_grant']['usd'], 'words' => (int) $this->config['prior_grant']['words']]
            : null;
    }

    public function declarations(): array
    {
        return $this->on('declarations') ? SeedGrant::DECLARATIONS : [];
    }

    // ── Eligibility and budget ──────────────────────────────────────────────

    /** Lead applicants must have served at NIMR for fewer than this many years; null when the call sets no limit. */
    public function serviceYears(): ?int
    {
        return $this->on('service_limit') ? (int) $this->config['service_limit']['years'] : null;
    }

    public function equipmentCap(): ?int
    {
        return $this->on('equipment_cap') ? $this->equipmentPercent : null;
    }

    /** Documents the full proposal takes: kind => [label, required]. */
    public function documents(): array
    {
        $out = [];
        foreach (SeedGrant::DOCUMENT_KINDS as $kind => [$label]) {
            $state = $this->config['documents'][$kind] ?? 'off';
            if ($state !== 'off') {
                $out[$kind] = [$label, $state === 'required'];
            }
        }

        return $out;
    }

    // ── Scored review ───────────────────────────────────────────────────────

    /**
     * Switched-on criteria of a stage: key => [name, what reviewers assess, maximum score].
     * A concept note is scored on those of the call's criteria marked for it, at the same maximums:
     * its reviewers mark each answer (conceptQuestions()) and the marks add up by criterion.
     */
    public function criteria(string $stage = 'proposal'): array
    {
        $out = [];
        $asked = $stage === 'concept' ? array_column($this->conceptQuestions(), 'criterion') : [];
        foreach (SeedGrant::CRITERIA as $key => [$name, $what]) {
            $c = $this->config['criteria'][$key] ?? null;
            if (! $c || empty($c['on'])) {
                continue;
            }
            if ($stage === 'concept') {
                if (! in_array($key, $asked, true)) {
                    continue;
                }
                $what = SeedGrant::CONCEPT_CRITERIA[$key][0];
            }
            $out[$key] = [$name, $what, (float) $c['max']];
        }

        return $out;
    }

    /**
     * What reviewers mark in this call's concept notes, in the note's order, from
     * SeedGrant::CONCEPT_QUESTIONS: key => [section, question, max, criterion]. Only the
     * questions about sections the call asks for, on criteria it scores notes on. A criterion's
     * maximum is shared among its questions in the guide's proportions, in half marks.
     *
     * @return array<string, array{section: string, question: string, max: float, criterion: string}>
     */
    public function conceptQuestions(): array
    {
        $sections = $this->sections('concept') + ['budget' => true];
        $max = [];
        foreach (array_keys(SeedGrant::CONCEPT_CRITERIA) as $criterion) {
            $c = $this->config['criteria'][$criterion] ?? null;
            $mine = array_filter(SeedGrant::CONCEPT_QUESTIONS, fn ($q) => $q[3] === $criterion && isset($sections[$q[0]]));
            if (empty($c['on']) || empty($c['concept']) || ! $mine) {
                continue;
            }
            $halves = (int) round((float) $c['max'] * 2);
            $weight = array_sum(array_column($mine, 2));
            $exact = array_map(fn ($q) => $halves * $q[2] / $weight, $mine);
            $share = array_map(fn ($n) => (int) floor($n + 1e-9), $exact);
            // The half marks left over go where rounding down took most.
            $lost = array_map(fn ($k) => $exact[$k] - $share[$k], array_combine(array_keys($mine), array_keys($mine)));
            arsort($lost);
            foreach (array_slice(array_keys($lost), 0, $halves - array_sum($share)) as $key) {
                $share[$key]++;
            }
            $max += array_map(fn ($n) => $n / 2, $share);
        }

        $out = [];
        foreach (SeedGrant::CONCEPT_QUESTIONS as $key => [$section, $question, , $criterion]) {
            if (($max[$key] ?? 0) > 0) {
                $out[$key] = ['section' => $section, 'question' => $question, 'max' => (float) $max[$key], 'criterion' => $criterion];
            }
        }

        return $out;
    }

    public function scored(string $stage = 'proposal'): bool
    {
        return $this->criteria($stage) !== [];
    }

    public function maxTotal(string $stage = 'proposal'): float
    {
        return array_sum(array_column($this->criteria($stage), 2));
    }

    /**
     * What GMU marks on a concept note itself, or null when the call leaves that criterion out or
     * does not score its notes: [name, what GMU judges, maximum].
     */
    public function gmuCriterion(): ?array
    {
        [$key, $question] = SeedGrant::GMU_CONCEPT_CRITERION;
        $c = $this->config['criteria'][$key] ?? null;

        return $this->scored('concept') && ! empty($c['on']) ? [SeedGrant::CRITERIA[$key][0], $question, (float) $c['max']] : null;
    }

    /** What a concept note is ranked out of: the reviewers' marks and GMU's own. */
    public function conceptMax(): float
    {
        return $this->maxTotal('concept') + ($this->gmuCriterion()[2] ?? 0);
    }

    public function passMark(): float
    {
        return (float) $this->config['pass_mark'];
    }

    /** Criteria with a minimum mean score of their own: key => minimum. */
    public function minimums(): array
    {
        $out = [];
        foreach (array_keys($this->criteria()) as $key) {
            $min = $this->config['criteria'][$key]['min'] ?? null;
            if ($min !== null && $min !== '') {
                $out[$key] = (float) $min;
            }
        }

        return $out;
    }

    /** Does a set of mean scores reach the call's threshold? A call without scoring has no threshold. */
    public function meetsThreshold(?array $means): bool
    {
        if (! $this->scored()) {
            return true;
        }
        if ($means === null || ($means['total'] ?? null) === null || $means['total'] < $this->passMark()) {
            return false;
        }
        foreach ($this->minimums() as $key => $min) {
            if (($means[$key] ?? 0) < $min) {
                return false;
            }
        }

        return true;
    }

    /** "and at least 12.5 on scientific quality and methods", or "" when no criterion has a minimum. */
    public function minimumsPhrase(string $joiner = ' and at least ', string $on = ' on '): string
    {
        return collect($this->minimums())
            ->map(fn ($min, $key) => $joiner . SeedGrant::trimNumber($min) . $on . mb_strtolower($this->criteria()[$key][0]))
            ->implode('');
    }

    /** Criteria that break ties, strongest first, from those switched on. */
    public function tieBreak(string $stage = 'proposal'): array
    {
        return array_values(array_intersect(SeedGrant::TIE_BREAK, array_keys($this->criteria($stage))));
    }

    // ── Approval ────────────────────────────────────────────────────────────

    /**
     * The approval chain, in order: GMU, then the DRCP, then the Director General. The same for
     * every call (the owner, 23 Nov 2026); an old call's "approval" switches are ignored.
     */
    public function approvalLevels(): array
    {
        return self::APPROVAL_LEVELS;
    }

    /** The level after this one, or null when this is the last. */
    public function nextApprovalLevel(string $level): ?string
    {
        $levels = $this->approvalLevels();
        $i = array_search($level, $levels, true);

        return $i === false ? null : ($levels[$i + 1] ?? null);
    }

    private function on(string $feature): bool
    {
        return ! empty($this->config[$feature]['on']);
    }
}
