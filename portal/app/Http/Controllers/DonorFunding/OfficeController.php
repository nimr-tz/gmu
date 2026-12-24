<?php

namespace App\Http\Controllers\DonorFunding;

use App\Http\Controllers\Controller;
use App\Models\CallTip;
use App\Models\DonorApplication as A;
use App\Models\DonorPerson;
use App\Models\DonorReview;
use App\Models\FundingCall;
use App\Models\User;
use App\Services\DonorFunding\Applying;
use App\Support\GrantFiles;
use App\Support\UploadRules;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;

/** GMU's side of donor applications: who is applying, the reviewers, the comments, the way up and the way back. */
class OfficeController extends Controller implements HasMiddleware
{
    public function __construct(private Applying $applying) {}

    /** GMU only, and never on an application they are part of. */
    public static function middleware(): array
    {
        return [new Middleware('role:coordinator,planning_officer'), new Middleware(function (Request $request, \Closure $next) {
            $a = $request->route('application');
            abort_if($a instanceof A && $a->involves($request->user()), 403, 'You are part of this application, so a colleague in GMU handles it.');

            return $next($request);
        })];
    }

    private function step(callable $do, string $done)
    {
        try {
            $do();
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', $done);
    }

    // ── Calls colleagues told GMU about ──────────────────────────────────────

    public function tips()
    {
        return view('donor.office.tips', ['waiting' => CallTip::with('user')->where('status', 'waiting')->oldest('answer_by')->get(), 'answered' => CallTip::with('user', 'call')->where('status', '!=', 'waiting')->latest('answered_at')->take(6)->get(),
            'calls' => FundingCall::where('status', 'open')->latest('id')->get(['id', 'title'])]);
    }

    public function answerTip(Request $request, CallTip $tip)
    {
        abort_unless($tip->status === 'waiting', 404);
        $data = $request->validateWithBag('tip' . $tip->id, ['posted' => ['required', 'boolean'], 'funding_call_id' => ['required_if:posted,1', 'nullable', Rule::exists('funding_calls', 'id')->where('status', 'open')], 'answer' => ['required_if:posted,0', 'nullable', 'string', 'max:1000']],
            ['funding_call_id.*' => 'Choose the call you posted.', 'answer.*' => 'Say why it is not posted. They read this.']);
        $call = $data['posted'] ? FundingCall::find($data['funding_call_id']) : null;

        return $this->step(fn () => $this->applying->answerTip($tip, $request->user(), $call, $call ? null : $data['answer']), $tip->user->name . ' has been told.');
    }

    // ── Applications ─────────────────────────────────────────────────────────

    public function index(Request $request)
    {
        $user = $request->user();
        $all = A::with(['lead', 'call.donor', 'people', 'reviews'])->where('status', '!=', A::CLOSED)->get()->reject(fn (A $a) => $a->involves($user));
        $groups = [
            'gmu'    => $all->filter(fn (A $a) => self::waitsOnGmu($a)),
            'others' => $all->filter(fn (A $a) => $a->isRunning() && ! self::waitsOnGmu($a)),
            'sent'   => $all->where('status', A::APPLIED),
        ];
        $show = array_key_exists($request->query('show', ''), $groups) ? $request->query('show') : ($groups['gmu']->isNotEmpty() ? 'gmu' : 'others');

        return view('donor.office.index', ['groups' => $groups, 'show' => $show, 'rows' => $groups[$show]->sortBy(fn (A $a) => $a->due_on ?? $a->applied_at)->values()]);
    }

    /** What GMU does next on it, in a few words; null when it is with someone else. */
    public static function next(A $a): ?string
    {
        return match (true) {
            $a->needs_lead_at !== null       => 'Find a new lead',
            $a->lead_unchecked_at !== null   => 'Check the new lead',
            $a->status === A::GMU            => 'Choose two reviewers',
            $a->status === A::REVIEWING && $a->reviewers()->count() < 2 => 'Replace a reviewer',
            $a->status === A::REVIEWING && $a->allCommented() => 'Send the comments',
            $a->status === A::CHECKING       => 'Check the new version',
            $a->status === A::APPROVED       => 'Add the signed letter',
            $a->status === A::PART_CHECK     => 'Check NIMR’s part',
            default => null,
        };
    }

    public static function waitsOnGmu(A $a): bool { return $a->isRunning() && self::next($a) !== null; }

    public function show(A $application)
    {
        $application->load(['lead', 'nextLead', 'call.donor', 'people.user', 'files', 'reviews.comments', 'reviews.reviewer', 'request']);

        return view('donor.office.show', self::job($application));
    }

    /** One application with who GMU can choose for it, for its page and for the desk. */
    public static function job(A $application): array
    {
        $taken = [...$application->people->pluck('user_id'), $application->lead_id, ...$application->reviews->pluck('reviewer_id')];
        $pool = fn ($roles) => User::holding($roles)->where('is_active', true)->whereNotIn('id', $taken)->orderBy('name')->get(['id', 'name', 'research_center']);

        return ['a' => $application, 'scientists' => $pool(User::RESEARCH_ROLES), 'finance' => $pool(['finance_officer'])];
    }

    public function reviewers(Request $request, A $application)
    {
        $data = $request->validate(['science' => ['required', 'exists:users,id'], 'budget' => ['required', 'exists:users,id']], ['science.*' => 'Choose a scientist.', 'budget.*' => 'Choose a finance officer.']);

        return $this->step(fn () => $this->applying->sendToReviewers($application, ['science' => User::find($data['science']), 'budget' => User::find($data['budget'])]), 'Both reviewers have it.');
    }

    public function replace(Request $request, A $application, DonorReview $review)
    {
        abort_unless($review->donor_application_id === $application->id, 404);
        $user = User::findOrFail($request->validate(['reviewer' => ['required', 'exists:users,id']], ['reviewer.*' => 'Choose someone.'])['reviewer']);

        return $this->step(fn () => $this->applying->replaceReviewer($review, $user), $user->name . ' has it now.');
    }

    public function remind(A $application, DonorReview $review)
    {
        abort_unless($review->donor_application_id === $application->id && $review->isOpen(), 404);

        return $this->step(fn () => $this->applying->remindReviewer($review), $review->reviewer->name . ' has been reminded.');
    }

    public function comments(Request $request, A $application)
    {
        $note = $request->validate(['note' => ['nullable', 'string', 'max:2000']])['note'] ?? null;

        return $this->step(fn () => $this->applying->passOnComments($application, $note), $application->lead->name . ' has the comments.');
    }

    public function back(Request $request, A $application)
    {
        $why = $request->validate(['why' => ['required', 'string', 'max:2000']], ['why.*' => 'Say what still needs to change.'])['why'];

        return $this->step(fn () => $this->applying->sendBack($application, $why), 'It is back with ' . $application->lead->name . '.');
    }

    public function up(A $application)
    {
        return $this->step(fn () => $this->applying->sendUp($application), 'It is with the DRCP.');
    }

    public function letter(Request $request, A $application)
    {
        abort_unless($application->status === A::APPROVED, 404);
        $request->validate(['file' => UploadRules::officeRequired()], ['file.*' => 'Choose the signed letter, a PDF or Word file of up to 10 MB.']);
        $this->applying->upload($application, $request->user(), 'letter', $request->file('file'));

        return back()->with('success', 'The letter is added.');
    }

    public function handOut(A $application)
    {
        return $this->step(fn () => $this->applying->handOut($application), $application->lead->name . ' has everything.');
    }

    public function part(Request $request, A $application)
    {
        $data = $request->validate(['yes' => ['required', 'boolean'], 'why' => ['required_if:yes,0', 'nullable', 'string', 'max:2000']], ['why.*' => 'Say what should change.']);

        return $this->step(fn () => $this->applying->answerPart($application, (bool) $data['yes'], $data['why'] ?? null), $application->lead->name . ' has been told.');
    }

    public function leadChecked(A $application)
    {
        return $this->step(fn () => $this->applying->leadChecked($application), $application->lead->name . ' can lead.');
    }

    /** GMU suggests someone for the team, or asks someone to lead. */
    public function suggest(Request $request, A $application)
    {
        $data = $request->validate(['user_id' => ['required', 'exists:users,id'], 'why' => ['nullable', 'string', 'max:600'], 'as' => ['required', Rule::in(['team', 'lead'])]], ['user_id.*' => 'Choose a colleague.']);
        $user = User::find($data['user_id']);

        return $this->step(fn () => $data['as'] === 'lead' ? $this->applying->handOver($application, $user) : $this->applying->suggest($application, $user, $data['why'] ?? null),
            $data['as'] === 'lead' ? $user->name . ' has been asked to lead.' : $application->lead->name . ' can now ask ' . $user->name . ' to join.');
    }

    // ── Who is applying for a call ───────────────────────────────────────────

    public function call(Request $request, FundingCall $call)
    {
        $user = $request->user();
        $all = $call->applications()->with(['lead', 'people.user', 'request'])->where('status', '!=', A::CLOSED)->get();

        return view('donor.office.call', ['call' => $call->load('donor'), 'leads' => $all->where('route', 'lead')->values(), 'consortia' => $all->where('route', 'consortium')->values(),
            'joining' => DonorPerson::with('user')->where('funding_call_id', $call->id)->whereNull('donor_application_id')->where('state', 'offered')->get(), 'tooMany' => $call->hasTooMany(), 'own' => $all->contains(fn (A $a) => $a->involves($user))]);
    }

    private function mayRun(Request $request, FundingCall $call): void
    {
        abort_if($call->applications()->with('people')->where('status', '!=', A::CLOSED)->get()->contains(fn (A $a) => $a->involves($request->user())), 403, 'You are part of an application to this call, so a colleague in GMU handles it.');
        abort_unless($call->hasTooMany(), 404);
    }

    public function invite(Request $request, FundingCall $call)
    {
        $this->mayRun($request, $call);

        return $this->step(fn () => $this->applying->inviteLeads($call), 'They have been invited to meet.');
    }

    public function toDrcp(Request $request, FundingCall $call)
    {
        $this->mayRun($request, $call);

        return $this->step(fn () => $this->applying->leadsToDrcp($call), 'The DRCP has been asked to decide.');
    }

    public function settle(Request $request, FundingCall $call)
    {
        $this->mayRun($request, $call);
        $winner = $call->leads()->with('people')->findOrFail($request->input('application'));

        return $this->step(fn () => $this->applying->settleLead($call, $winner), $winner->lead->name . ' leads, and the others are on the team.');
    }
}
