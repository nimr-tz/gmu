<?php

namespace App\Http\Controllers\DonorFunding;

use App\Http\Controllers\Controller;
use App\Models\CallTip;
use App\Models\DonorApplication;
use App\Models\DonorPerson;
use App\Models\DonorRequest;
use App\Models\FundingCall;
use App\Models\RegularCall;
use App\Models\User;
use App\Services\DonorFunding\Applying;
use App\Support\Days;
use App\Support\StaffNav;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/** Before an application: a call staff tell GMU about, "I'm applying", teams looking for people, and the regular calls. */
class ApplyController extends Controller
{
    public function __construct(private Applying $applying) {}

    /** Every active staff member but this one, for choosing people by name. */
    public static function colleagues(?User $except = null): Collection
    {
        return User::holding(User::RESEARCH_ROLES)->where('is_active', true)->when($except, fn ($q) => $q->where('id', '!=', $except->id))
            ->orderBy('name')->get(['id', 'name', 'research_center'])->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'centre' => (string) $u->research_center]);
    }

    private function staff(Request $request): User
    {
        abort_unless(StaffNav::isStaff($request->user()), 403);

        return $request->user();
    }

    // ── Tell GMU about a call ────────────────────────────────────────────────

    public function tell(Request $request)
    {
        $user = $this->staff($request);

        return view('donor.tell', ['tips' => CallTip::with('call')->where('user_id', $user->id)->latest('id')->take(5)->get(), 'sent' => session('told')]);
    }

    public function storeTell(Request $request)
    {
        $user = $this->staff($request);
        if ($request->input('how') === 'consortium') {
            $a = $this->storeConsortium($request, $user);

            return redirect()->route('donor.applications.show', $a)->with('success', 'Thank you. Only GMU can see this. Next, add what NIMR will do and its budget.');
        }
        $data = $request->validate(['link' => ['required', 'url:http,https', 'max:500']], ['link.*' => 'Paste the full link to the call, starting with https://']);
        $tip = $this->applying->tell($user, $data['link']);

        return redirect()->route('donor.tell')->with('told', $tip->answer_by->format('j M Y'));
    }

    // ── I'm applying ─────────────────────────────────────────────────────────

    public function create(Request $request, FundingCall $call)
    {
        $user = $this->staff($request);
        abort_unless($call->status === 'open' && ! Days::isPast($call->deadline), 404);
        if ($mine = $call->applications()->where('lead_id', $user->id)->running()->first()) {
            return redirect()->route('donor.applications.show', $mine);
        }

        return view('donor.apply', ['call' => $call, 'regular' => null, 'title' => $call->title, 'closes' => $call->deadline, 'people' => self::colleagues($user), 'action' => route('donor.apply.store', $call),
            'offered' => DonorPerson::where('funding_call_id', $call->id)->where('user_id', $user->id)->where('state', 'offered')->first()]);
    }

    public function store(Request $request, FundingCall $call)
    {
        $user = $this->staff($request);
        abort_unless($call->status === 'open' && ! Days::isPast($call->deadline), 404);
        $how = $request->validate(['how' => ['required', Rule::in(['team', 'need', 'join', 'consortium'])]], ['how.*' => 'Choose how you are applying.'])['how'];

        if ($how === 'join') {
            $brings = $request->validate(['brings' => ['required', 'string', 'min:10', 'max:600']], ['brings.*' => 'Say what you can bring, in a sentence or two.'])['brings'];
            $this->applying->offerToCall($user, $call, $brings);

            return redirect()->route('donor.apply', $call)->with('success', 'Your offer is saved. Whoever leads sees it, and tells you either way.');
        }
        if ($how === 'consortium') {
            $a = $this->storeConsortium($request, $user, $call);

            return redirect()->route('donor.applications.show', $a)->with('success', 'Only GMU can see this. Next, add what NIMR will do and its budget.');
        }

        return $this->start($request, $user, $call, $how, null);
    }

    public function createRegular(Request $request, RegularCall $regular)
    {
        abort_unless($regular->allYear(), 404);

        return view('donor.apply', ['call' => null, 'regular' => $regular, 'title' => $regular->title, 'closes' => null, 'people' => self::colleagues($this->staff($request)), 'action' => route('donor.regular.apply.store', $regular), 'offered' => null]);
    }

    public function storeRegular(Request $request, RegularCall $regular)
    {
        $user = $this->staff($request);
        abort_unless($regular->allYear(), 404);
        $data = $request->validate(['how' => ['required', Rule::in(['team', 'need'])], 'closes_on' => ['required', 'date', 'after:' . today()->addDays(13)->toDateString()]],
            ['how.*' => 'Choose how you are applying.', 'closes_on.*' => 'Choose the date you want to send it, at least two weeks from now.']);

        return $this->start($request, $user, $regular, $data['how'], \Carbon\CarbonImmutable::parse($data['closes_on']));
    }

    private function start(Request $request, User $user, FundingCall|RegularCall $call, string $how, $closes)
    {
        $team = [];
        $need = null;
        if ($how === 'team') {
            $team = $request->validate(['people' => ['required', 'array', 'min:1', 'max:20'], 'people.*' => ['integer', Rule::exists('users', 'id')->where('is_active', true)]], ['people.*' => 'Add at least one person to your team.'])['people'];
        } else {
            $need = $this->need($request, true, $call->title);
        }
        $a = $this->attempt(fn () => $this->applying->lead($user, $call, $closes, $team, $need));

        return $a instanceof DonorApplication ? redirect()->route('donor.applications.time', $a)->with('success', $how === 'team' ? 'You are applying. Your colleagues have been asked to join.' : 'You are applying. Staff can now offer to join your team.') : $a;
    }

    /** What staff read when a lead looks for people. A consortium's words may not give away the donor or the call. */
    private function need(Request $request, bool $required, ?string $topic = null, array $secret = []): ?array
    {
        if (! $required && ! $request->boolean('needs_people')) {
            return null;
        }
        $hidden = function (string $attribute, mixed $value, Closure $fail) use ($secret) {
            foreach (array_filter($secret) as $word) {
                if (mb_strlen($word) > 3 && mb_stripos((string) $value, $word) !== false) {
                    $fail('Leave out “' . $word . '”. Staff must not see the donor, the consortium or the call.');
                }
            }
        };
        $data = $request->validate(['needs' => ['required', 'string', 'max:200', $hidden], 'topic' => [$topic ? 'nullable' : 'required', 'string', 'max:200', $hidden], 'time' => ['nullable', 'string', 'max:120', $hidden], 'reply_by' => ['required', 'date', 'after:today']],
            ['needs.required' => 'Say who you need.', 'topic.required' => 'Say what the work is about, in general words.', 'reply_by.*' => 'Choose a date after today to reply by.']);
        $data['topic'] = $data['topic'] ?? null ?: $topic;

        return $data;
    }

    private function storeConsortium(Request $request, User $user, ?FundingCall $call = null): DonorApplication
    {
        $data = $request->validate(['consortium_lead' => ['required', 'string', 'max:255'], 'nimr_part' => ['required', 'string', 'max:2000']]
            + ($call ? [] : ['call_title' => ['required', 'string', 'max:255'], 'closes_on' => ['required', 'date', 'after:today']]),
            ['consortium_lead.required' => 'Say who leads the consortium.', 'nimr_part.required' => 'Say what NIMR will do.', 'call_title.required' => 'Give the name of the call.', 'closes_on.*' => 'Give the donor’s deadline, after today.']);
        $title = $call?->title ?? $data['call_title'];

        return $this->applying->consortium($user, $data + ['call_title' => $title, 'closes_on' => $call?->deadline->toDateString()], $call, $this->need($request, false, null, [$title, $data['consortium_lead'], $call?->donor?->name, $call?->donor?->acronym]));
    }

    // ── Teams looking for people ─────────────────────────────────────────────

    public function teams(Request $request)
    {
        $user = $this->staff($request);
        $open = DonorRequest::with('application.people')->open()->whereHas('application', fn ($q) => $q->running())->orderBy('reply_by')->get();

        return view('donor.teams', ['requests' => $open->reject(fn (DonorRequest $r) => $r->application->includes($user)), 'user' => $user]);
    }

    public function offer(Request $request, DonorRequest $need)
    {
        $user = $this->staff($request);
        abort_unless(DonorRequest::open()->whereKey($need->id)->exists(), 404);
        $brings = $request->validateWithBag('offer' . $need->id, ['brings' => ['required', 'string', 'min:10', 'max:600']], ['brings.*' => 'Say what you can bring, in a sentence or two.'])['brings'];

        return $this->attempt(fn () => $this->applying->offer($need->application, $user, $brings)) ?? back()->with('success', 'Your offer is sent. They tell you either way.');
    }

    // ── Regular calls ────────────────────────────────────────────────────────

    public function regular(Request $request)
    {
        $user = $request->user();
        $calls = RegularCall::orderBy('title')->get();

        return view('donor.regular', ['yearly' => $calls->reject->allYear()->sortBy(fn (RegularCall $c) => $c->nextOpening()), 'always' => $calls->filter->allYear(),
            'watching' => $user->belongsToMany(RegularCall::class)->pluck('regular_calls.id')->all(), 'staff' => StaffNav::isStaff($user), 'gmu' => $user->can('create', FundingCall::class)]);
    }

    public function watch(Request $request, RegularCall $regular)
    {
        $regular->watchers()->toggle([$this->staff($request)->id]);

        return back();
    }

    public function storeRegularCall(Request $request)
    {
        $this->authorize('create', FundingCall::class);
        $data = $request->validate(['title' => ['required', 'string', 'max:255'], 'donor_name' => ['required', 'string', 'max:255'], 'link' => ['nullable', 'url:http,https', 'max:500'], 'months' => ['nullable', 'array'], 'months.*' => ['integer', 'between:1,12']]);
        RegularCall::create(['months' => array_map('intval', $data['months'] ?? []) ?: null] + $data);

        return back()->with('success', '“' . $data['title'] . '” is on the list.');
    }

    public function destroyRegularCall(RegularCall $regular)
    {
        $this->authorize('create', FundingCall::class);
        $regular->delete();

        return back()->with('success', '“' . $regular->title . '” is off the list.');
    }

    /** Run a step; a step that cannot be taken says why, in the workflow's own words. */
    private function attempt(callable $step): mixed
    {
        try {
            return $step();
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }
}
