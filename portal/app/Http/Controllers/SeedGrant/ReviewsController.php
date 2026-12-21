<?php

namespace App\Http\Controllers\SeedGrant;

use App\Http\Controllers\Controller;
use App\Models\Seed\SeedReview;
use App\Models\Seed\SeedReviewerAssignment;
use App\Services\SeedGrant\Workflow;
use App\Support\RoleSwitch;
use App\Support\SeedGrant;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;

/**
 * A reviewer's own reviews. Nothing is shown before they agree the reviewer
 * declaration, once (owner, 21 Dec 2026). A full proposal also stays hidden
 * until they answer its own question on interests.
 */
class ReviewsController extends Controller implements HasMiddleware
{
    /** The reviewer declaration: [icon, title, what the reviewer agrees to]. */
    public const AGREEMENT = [
        ['award', 'I will be fair and credible', 'I will judge every application on its merits and against the call’s criteria, without favour or bias towards any person, centre or topic. My marks and comments will be my own, and I will be able to stand by them.'],
        ['lock', 'I will keep it confidential', 'I will not share, discuss or use anything I read in an application, or in a review, outside this portal. I will not tell anyone which applications I review.'],
    ];

    public function __construct(private Workflow $workflow) {}

    /** Every review page waits behind the declaration, whichever link the reviewer came by. */
    public static function middleware(): array
    {
        return [new Middleware(function (Request $request, \Closure $next) {
            $user = $request->user();
            if ($user->reviewer_agreed_at || ! RoleSwitch::isReviewer($user)) {
                return $next($request);
            }
            session(['url.intended' => $request->isMethod('GET') ? $request->fullUrl() : url()->previous(route('seed.reviews.index'))]);

            // Anything typed in a review already open goes along, so it is there when they come back.
            return redirect()->route('seed.reviews.agreement')->withInput();
        }, except: ['agreement', 'agree'])];
    }

    public function agreement(Request $request)
    {
        if (! RoleSwitch::isReviewer($request->user())) {
            return redirect()->route('seed.reviews.index');
        }
        // Once agreed, the same page shows what they agreed and when.
        if ($request->user()->reviewer_agreed_at) {
            return view('seed.reviews-declaration', ['user' => $request->user(), 'statements' => self::AGREEMENT]);
        }
        session()->reflash();

        return view('seed.reviews-agreement', ['user' => $request->user(), 'statements' => self::AGREEMENT]);
    }

    public function agree(Request $request)
    {
        abort_unless(RoleSwitch::isReviewer($request->user()), 403);
        session()->reflash();
        $request->validate(['agree' => ['accepted']], ['agree.accepted' => 'Tick the box to agree before you continue.']);

        if (! $request->user()->reviewer_agreed_at) {
            $request->user()->forceFill(['reviewer_agreed_at' => now()])->save();
        }

        return redirect()->intended(route('seed.reviews.index'));
    }

    public function index(Request $request)
    {
        $this->workflow->releaseOverdue(['reviewer_id' => $request->user()->id]);
        $assignments = SeedReviewerAssignment::with(['application.rounds.reviews', 'application.call'])
            ->where('reviewer_id', $request->user()->id)
            ->whereNull('removed_at')
            ->latest()
            ->get();

        [$todo, $done] = $assignments->partition(fn ($a) => $this->needsAction($a));

        // A scoring guide for each call the reviewer has work in (to do first), else the default call.
        $guideCalls = ($todo->isNotEmpty() ? $todo : $assignments)->map(fn ($a) => $a->application->call)->filter()->unique('id')->values();
        if ($guideCalls->isEmpty() && ($current = \App\Models\Seed\SeedCall::current())) {
            $guideCalls = collect([$current]);
        }

        return view('seed.reviews-index', ['todo' => $todo, 'done' => $done, 'guideCalls' => $guideCalls]);
    }

    /** What the reviewer has submitted, by call, with their marks and what became of each. */
    public function reviewed(Request $request)
    {
        $byMark = $request->query('sort') === 'mark';
        $done = SeedReviewerAssignment::with(['application.rounds.reviews', 'application.call'])
            ->where('reviewer_id', $request->user()->id)->whereNull('removed_at')->get()
            ->reject(fn ($a) => $this->needsAction($a))
            ->map(function ($a) {
                $round = $a->application->stageRounds($a->stage)->filter(fn ($r) => $a->submittedIn($r))->last();

                return ['assignment' => $a, 'round' => $round, 'review' => $a->submittedIn($round)];
            })
            ->sortByDesc(fn ($d) => [$byMark ? (float) ($d['review']?->total ?? -1) : 0, $d['review']?->submitted_at?->timestamp ?? 0]);

        // One list for each call and stage: the two stages are marked differently.
        $groups = $done->groupBy(fn ($d) => $d['assignment']->application->seed_call_id . $d['assignment']->stage)
            ->sortByDesc(fn ($g) => $g->max(fn ($d) => $d['review']?->submitted_at?->timestamp ?? 0));

        return view('seed.reviews-done', ['groups' => $groups, 'count' => $done->count(), 'byMark' => $byMark]);
    }

    public function show(Request $request, SeedReviewerAssignment $assignment)
    {
        $this->authorizeReviewer($request, $assignment);
        $assignment->load(['application.call', 'application.budgetItems', 'application.documents', 'application.rounds.reviews.assignment']);

        $application = $assignment->application;
        $round = $application->openRound($assignment->stage) ?? $application->latestRound($assignment->stage);

        // GMU is told when a concept-note reviewer has not opened it within a day.
        if ($assignment->stage === 'concept' && $assignment->opened_at === null && $round?->isOpen()) {
            $assignment->forceFill(['opened_at' => now()])->saveQuietly();
        }
        $review = $round ? SeedReview::where('seed_review_round_id', $round->id)->where('seed_reviewer_assignment_id', $assignment->id)->first() : null;
        $previousRound = $round && $round->number > 1
            ? $application->stageRounds($assignment->stage)->firstWhere('number', $round->number - 1)
            : null;

        // A concept note has its own page, marked answer by answer as it is read.
        $marking = $assignment->stage === 'concept' && $assignment->coi_status === 'none';

        return view($marking ? 'seed.review-concept' : 'seed.review-show', [
            'next'          => $marking ? $this->waiting($request)->first(fn ($a) => $a->id !== $assignment->id) : null,
            'assignment'    => $assignment,
            'application'   => $application,
            'round'         => $round,
            'review'        => $review,
            'previousRound' => $previousRound,
            'previousReview'=> $previousRound?->reviews->firstWhere('seed_reviewer_assignment_id', $assignment->id),
            // Which sections changed since the reviewer last read it (rounds sent before notes were kept: unknown).
            'changed'       => $round && $previousRound ? $this->workflow->changedSince($round) : null,
        ]);
    }

    public function declare(Request $request, SeedReviewerAssignment $assignment)
    {
        $this->authorizeReviewer($request, $assignment);

        $data = $request->validate([
            'conflict' => ['required', Rule::in(['0', '1'])],
            'coi_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->workflow->declareInterest($assignment, $data['conflict'] === '1', $data['coi_note'] ?? null);

        return $data['conflict'] === '1'
            ? redirect()->route('seed.reviews.index')->with('success', 'Thank you. GMU will reassign this review.')
            : redirect()->route('seed.reviews.show', $assignment)->with('success', 'Declaration recorded. You can now review.');
    }

    /** "I can't review this": GMU is told at once and picks someone else. */
    public function decline(Request $request, SeedReviewerAssignment $assignment)
    {
        $this->authorizeReviewer($request, $assignment);
        $data = $request->validate(['decline_note' => ['nullable', 'string', 'max:1000']]);

        $this->workflow->declineReview($assignment, $data['decline_note'] ?? null);

        return redirect()->route('seed.reviews.index')->with('success', 'Thank you for saying so. GMU has been told and will ask someone else.');
    }

    public function save(Request $request, SeedReviewerAssignment $assignment)
    {
        $this->authorizeReviewer($request, $assignment);

        $rules = [
            'recommendation'    => ['nullable', Rule::in(array_keys(SeedReview::RECOMMENDATIONS))],
            'comments'          => ['nullable', 'string', 'max:10000'],
            'confidential_note' => ['nullable', 'string', 'max:5000'],
        ];
        $form = $assignment->application->call->form();
        // A concept note is marked answer by answer; a full proposal is scored by criterion.
        if ($assignment->stage === 'concept') {
            foreach ($form->conceptQuestions() as $key => $q) {
                $rules["marks.{$key}"] = ['nullable', 'numeric', 'min:0', "max:{$q['max']}"];
            }
        } else {
            foreach ($form->criteria('proposal') as $key => [, , $max]) {
                $rules["scores.{$key}"] = ['nullable', 'numeric', 'min:0', "max:{$max}"];
            }
        }
        $data = $request->validate($rules);

        $submit = $request->input('action') === 'submit';
        $review = $this->workflow->saveReview($assignment, $data, $submit);

        // The concept review page saves by itself in the background.
        if ($request->expectsJson()) {
            return response()->json(['saved_at' => $review->updated_at->format('H:i')]);
        }

        return $submit
            ? redirect()->route('seed.reviews.index')->with('success', 'Review submitted. Thank you.')
            : redirect()->route('seed.reviews.show', $assignment)->with('success', 'Draft saved.');
    }

    /** The reviews still waiting on this reviewer, least time left first. */
    private function waiting(Request $request): \Illuminate\Support\Collection
    {
        return SeedReviewerAssignment::with(['application.rounds.reviews', 'application.call'])
            ->where('reviewer_id', $request->user()->id)->whereNull('removed_at')->get()
            ->filter(fn ($a) => $this->needsAction($a))
            ->sortBy(fn ($a) => $this->endsAt($a)?->timestamp ?? PHP_INT_MAX)->values();
    }

    /** When this review must be in: a concept note's own 48 hours, or a full proposal's due day (to its end). */
    public static function endsAt(SeedReviewerAssignment $assignment): ?\Illuminate\Support\Carbon
    {
        return $assignment->stage === 'concept'
            ? $assignment->due_at
            : $assignment->application->openRound($assignment->stage)?->due_at?->copy()->endOfDay();
    }

    private function authorizeReviewer(Request $request, SeedReviewerAssignment $assignment): void
    {
        abort_unless($assignment->reviewer_id === $request->user()->id, 403);

        // Out of time, whether the note was taken back earlier or runs out now: say so on My reviews.
        if ($this->workflow->releaseOverdue(['id' => $assignment->id])) {
            $assignment->refresh();
        }
        if ($assignment->removed_at && $assignment->released_at) {
            $ended = 'Your ' . Workflow::REVIEW_HOURS . ' hours to review ' . $assignment->application->reference . ' ended at ' . $assignment->due_at->format('j M Y H:i') . ' EAT, so it has gone back to GMU for another reviewer.';
            throw new HttpResponseException($request->expectsJson()
                ? response()->json(['message' => $ended], 410)
                : redirect()->route('seed.reviews.index')->with('ended', $ended));
        }

        abort_unless($assignment->removed_at === null, 403);
    }

    /** Declaration outstanding, or an open round without this reviewer's submitted review. */
    public function needsAction(SeedReviewerAssignment $assignment): bool
    {
        if ($assignment->coi_status === 'pending') {
            return true;
        }
        if ($assignment->coi_status !== 'none') {
            return false;
        }
        $round = $assignment->application->openRound($assignment->stage);

        return $round && ! $round->reviews->where('seed_reviewer_assignment_id', $assignment->id)->whereNotNull('submitted_at')->count();
    }
}
