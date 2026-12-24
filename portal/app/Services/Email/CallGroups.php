<?php

namespace App\Services\Email;

use App\Models\EmailContact;
use App\Models\Seed\SeedApplication;
use App\Models\Seed\SeedCall;
use App\Models\Seed\SeedReviewerAssignment;
use App\Support\SeedGrant as S;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The people in a call, for the email manager (the owner, 24 Dec 2026): who applied, who only
 * started, who was shortlisted or not, and who reviews its notes. The portal works them out when
 * the email goes, so nobody keeps these lists by hand. A result GMU still holds changes no status,
 * so it puts nobody in a shortlist group before the applicants have been told.
 *
 * An audience names a group as "call id:group", e.g. "12:applied".
 */
class CallGroups
{
    /** key => [on the form, after "Everyone who", who that is] */
    public const GROUPS = [
        'applied'     => ['Applied', 'applied to', 'Submitted a concept note'],
        'started'     => ['Started, not submitted', 'started, but did not submit, in', 'Still a draft'],
        'shortlisted' => ['Shortlisted', 'was shortlisted in', 'Asked for a full proposal'],
        'declined'    => ['Not shortlisted', 'was not shortlisted in', 'Told their note was not shortlisted'],
        'reviewers'   => ['Reviewers', 'reviews for', 'On the review panel of this call'],
    ];

    /** The groups in this that are written properly: ["12:applied", …]. */
    public static function clean(mixed $keys): array
    {
        return array_values(array_unique(array_filter((array) $keys,
            fn ($k) => is_string($k) && preg_match('/^[1-9]\d{0,9}:([a-z]+)$/D', $k, $m) && isset(self::GROUPS[$m[1]]))));
    }

    /** The user ids in a group, as a subquery: of one call, or of every call with its id beside them. */
    private function users(string $group, ?int $callId = null): Builder
    {
        if ($group === 'reviewers') {
            return SeedReviewerAssignment::query()->active()
                ->join('seed_applications', 'seed_applications.id', '=', 'seed_reviewer_assignments.seed_application_id')
                ->when($callId, fn ($q) => $q->where('seed_applications.seed_call_id', $callId))
                ->select('seed_reviewer_assignments.reviewer_id');
        }
        $query = SeedApplication::query()->when($callId, fn ($q) => $q->where('seed_call_id', $callId))->select('pi_id');

        return match ($group) {
            // One GMU returned for correction is a draft again, and has still applied.
            'applied'     => $query->where(fn ($q) => $q->where('status', '!=', S::DRAFT)->orWhereNotNull('concept_submitted_at')),
            'started'     => $query->where('status', S::DRAFT)->whereNull('concept_submitted_at'),
            'shortlisted' => $query->whereNotIn('status', S::CONCEPT_STATUSES),
            'declined'    => $query->where('status', S::CONCEPT_DECLINED),
        };
    }

    /** Narrows a query on the address book to these groups, each added to what is there already. */
    public function orWhereIn(Builder $contacts, array $keys): void
    {
        foreach (self::clean($keys) as $key) {
            [$call, $group] = explode(':', $key);
            $contacts->orWhereIn('email_contacts.user_id', $this->users($group, (int) $call));
        }
    }

    /** Everyone in one group, by name, with those who asked us to stop. */
    public function names(SeedCall $call, string $group): Collection
    {
        return EmailContact::current()->with('user')->whereIn('user_id', $this->users($group, $call->id))->get()
            ->sortBy(fn ($c) => mb_strtolower($c->displayName() ?? $c->email))->values();
    }

    /** The calls to choose from: those running first, then closed ones by year, the newest first. */
    public function calls(): Collection
    {
        $counts = [];
        foreach (array_keys(self::GROUPS) as $group) {
            [$call, $person] = $group === 'reviewers' ? ['seed_applications.seed_call_id', 'seed_reviewer_assignments.reviewer_id'] : ['seed_call_id', 'pi_id'];
            $counts[$group] = $this->users($group)->reorder()->select([])
                ->whereIn($person, EmailContact::reachable()->whereNotNull('user_id')->select('user_id'))
                ->selectRaw("{$call} as call_id, count(distinct {$person}) as n")->groupBy($call)
                ->toBase()->pluck('n', 'call_id');
        }

        return SeedCall::where('status', '!=', 'draft')->latest('id')->get()
            ->map(function (SeedCall $call) use ($counts) {
                $running = $call->status === 'open';
                $closes = $call->conceptClosesAt();
                $year = (int) ($call->concept_deadline ?? $call->created_at)?->format('Y');
                $when = $closes ? ($running ? 'Concept notes ' . ($call->acceptingConceptNotes() ? 'close ' : 'closed ') : 'Closed ') . $closes->format('j M Y') : ($running ? 'No closing date' : 'Closed');

                return [
                    'id'      => $call->id,
                    'title'   => $call->title,
                    'code'    => $call->code,
                    'tint'    => $call->tintClass(),
                    'when'    => $when,
                    'running' => $running,
                    'part'    => $running ? 'Running now' : 'Closed ' . $year,
                    'year'    => $year,
                    'find'    => mb_strtolower(implode(' ', [$call->title, $call->code, $call->fiscal_year, $year, $when])),
                    'applied' => (int) ($counts['applied'][$call->id] ?? 0),
                    'groups'  => collect(self::GROUPS)->map(fn ($g, $key) => [
                        'key' => $call->id . ':' . $key, 'label' => $g[0], 'who' => $g[2], 'n' => (int) ($counts[$key][$call->id] ?? 0),
                        'names' => route('admin.emails.call-names', [$call, $key]),
                    ])->values()->all(),
                ];
            })
            ->sort(fn ($a, $b) => [$b['running'], $b['running'] ? 0 : $b['year'], $b['id']] <=> [$a['running'], $a['running'] ? 0 : $a['year'], $a['id']])
            ->values();
    }

    /** The groups in words, for the person sending: "Everyone who applied to Laboratory Innovation Fund (2526LI)". */
    public function describe(array $keys): array
    {
        $keys = self::clean($keys);
        $calls = SeedCall::whereIn('id', array_map('intval', $keys))->get()->keyBy('id');

        return collect($keys)->map(function ($key) use ($calls) {
            [$id, $group] = explode(':', $key);
            $call = $calls[$id] ?? null;

            return $call ? 'Everyone who ' . self::GROUPS[$group][1] . ' ' . $call->title . ' (' . $call->code . ')' : null;
        })->filter()->values()->all();
    }
}
