<?php

namespace App\Http\Controllers\DonorFunding;

use App\Http\Controllers\Controller;
use App\Models\DonorApplication as A;
use App\Models\DonorFile;
use App\Models\DonorPerson;
use App\Models\User;
use App\Services\DonorFunding\Applying;
use App\Support\GrantFiles;
use App\Support\UploadRules;
use App\Support\ZipFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** The lead's and the team's own pages on one donor application, one page for each step. */
class ApplicationsController extends Controller
{
    public function __construct(private Applying $applying) {}

    private function mine(Request $request, A $application, bool $lead = false): User
    {
        $user = $request->user();
        abort_unless($lead ? $application->lead_id === $user->id : $application->includes($user), 403);

        return $user;
    }

    /** Run a step, then come back to the page with what happened. */
    private function step(callable $do, string $done, ?string $to = null)
    {
        try {
            $do();
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return ($to ? redirect()->to($to) : back())->with('success', $done);
    }

    public function show(Request $request, A $application)
    {
        $user = $request->user();
        $application->load(['lead', 'call.donor', 'people.user', 'files', 'reviews.comments', 'request', 'nextLead']);
        $asked = $application->people->where('user_id', $user->id)->where('state', 'asked')->first();
        abort_unless($application->includes($user) || $asked || $application->next_lead_id === $user->id, 403);

        if ($asked || $application->next_lead_id === $user->id) {
            return view('donor.invited', ['a' => $application, 'asked' => $asked]);
        }

        return view('donor.application', ['a' => $application, 'leads' => $application->lead_id === $user->id, 'user' => $user,
            'colleagues' => $application->lead_id === $user->id && in_array($application->status, [A::TEAM, A::DRAFT, A::PART], true) ? ApplyController::colleagues($user) : collect()]);
    }

    public function time(Request $request, A $application)
    {
        $this->mine($request, $application);
        abort_if($application->isConsortium(), 404);

        return view('donor.time', ['a' => $application->load('call'), 'time' => $application->time()]);
    }

    // ── The team ─────────────────────────────────────────────────────────────

    public function ask(Request $request, A $application)
    {
        $this->mine($request, $application, true);
        $data = $request->validate(['user_id' => ['required', Rule::exists('users', 'id')->where('is_active', true)], 'part' => ['nullable', 'string', 'max:120']], ['user_id.*' => 'Choose a colleague.']);
        $user = User::findOrFail($data['user_id']);

        return $this->step(fn () => $this->applying->ask($application, $user, $data['part'] ?? null), $user->name . ' has been asked to join.');
    }

    public function need(Request $request, A $application)
    {
        $this->mine($request, $application, true);
        abort_if($application->isConsortium(), 404);
        $data = $request->validate(['needs' => ['required', 'string', 'max:200'], 'time' => ['nullable', 'string', 'max:120'], 'reply_by' => ['required', 'date', 'after:today']], ['needs.required' => 'Say who you need.', 'reply_by.*' => 'Choose a date after today to reply by.']);

        return $this->step(fn () => $this->applying->needPeople($application, $data + ['topic' => $application->call_title]), 'Staff can now offer to join your team.');
    }

    public function answerAsk(Request $request, A $application)
    {
        $person = $application->people()->where('user_id', $request->user()->id)->where('state', 'asked')->firstOrFail();
        $yes = $request->boolean('yes');

        return $this->step(fn () => $this->applying->answerAsk($person, $yes), $yes ? 'You are on the team.' : 'Thank you for answering. ' . $application->lead->name . ' has been told.', $yes ? null : route('my-grants'));
    }

    public function pick(Request $request, A $application, DonorPerson $person)
    {
        $this->mine($request, $application, true);
        abort_unless($application->offers()->contains('id', $person->id), 404);

        return $this->step(fn () => $this->applying->pick($application, $person), $person->state === 'suggested' ? $person->user->name . ' has been asked to join.' : $person->user->name . ' is on your team.');
    }

    public function draft(Request $request, A $application)
    {
        $this->mine($request, $application, true);

        return $this->step(fn () => $this->applying->startDraft($application), 'Your team is set. You can start the draft.');
    }

    public function handOver(Request $request, A $application)
    {
        $this->mine($request, $application, true);
        abort_unless($application->isRunning(), 404);
        $to = $request->filled('to') ? $application->team()->firstWhere('user_id', (int) $request->input('to'))?->user : null;
        abort_if($request->filled('to') && ! $to, 422);

        return $this->step(fn () => $this->applying->handOver($application, $to), $to ? $to->name . ' has been asked. You lead until they agree.' : 'GMU has been told, and will look for a new lead with you.');
    }

    public function answerHandOver(Request $request, A $application)
    {
        abort_unless($application->next_lead_id === $request->user()->id, 403);
        $yes = $request->boolean('yes');

        return $this->step(fn () => $this->applying->answerHandOver($application, $request->user(), $yes), $yes ? 'You now lead this application.' : 'Thank you for answering.', $yes ? null : route('my-grants'));
    }

    // ── The documents ────────────────────────────────────────────────────────

    public function details(Request $request, A $application)
    {
        $this->mine($request, $application);
        abort_unless(in_array($application->status, [A::DRAFT, A::ANSWERING], true), 404);
        $application->update($request->validate(['title' => ['required', 'string', 'max:255'], 'amount' => ['required', 'numeric', 'min:1', 'max:9999999999'], 'currency' => ['required', 'string', 'max:10'], 'years' => ['required', 'integer', 'between:1,10']],
            ['title.required' => 'Give your proposal a title.', 'amount.*' => 'Give the amount you ask for, in figures.', 'years.*' => 'Give the length in years, from 1 to 10.']));

        return back()->with('success', 'Saved.');
    }

    public function upload(Request $request, A $application)
    {
        $user = $this->mine($request, $application);
        abort_unless(in_array($application->status, [A::DRAFT, A::ANSWERING, A::PART], true), 404);
        $data = $request->validate(['kind' => ['required', Rule::in(array_keys($application->kinds()))], 'file' => UploadRules::officeRequired(UploadRules::MAX_LARGE)], ['file.*' => 'Choose a Word, Excel or PDF file of up to 20 MB.']);
        $file = $this->applying->upload($application, $user, $data['kind'], $request->file('file'));

        return back()->with('success', $application->kinds()[$file->kind] . ': version ' . $file->version . ' is uploaded.');
    }

    /** One document, for whoever has the application in front of them. */
    public function download(Request $request, A $application, DonorFile $file)
    {
        abort_unless($file->donor_application_id === $application->id && self::mayRead($request->user(), $application, $file), 403);

        return GrantFiles::download($file->path, $file->name);
    }

    /** The team; GMU; a reviewer, for what their review covers; the DRCP and the DG once it reached them. */
    public static function mayRead(User $user, A $a, ?DonorFile $file = null): bool
    {
        if ($a->includes($user) || $user->hasAnyRole(['coordinator', 'planning_officer'])) {
            return true;
        }
        if (! $a->isConsortium() && $a->sent_up_at && $user->hasAnyRole(['drcp', 'dg'])) {
            return true;
        }
        $review = $a->reviews->whereNull('left_at')->firstWhere('reviewer_id', $user->id);

        return $review && $file && in_array($file->kind, \App\Models\DonorReview::KINDS[$review->kind][2], true);
    }

    public function send(Request $request, A $application)
    {
        $this->mine($request, $application, true);

        return $application->isConsortium()
            ? $this->step(fn () => $this->applying->sendPart($application), 'NIMR’s part is with GMU.')
            : $this->step(fn () => $this->applying->sendDraft($application), 'Your draft is with GMU.');
    }

    public function answers(Request $request, A $application)
    {
        $this->mine($request, $application);
        $answers = (array) $request->validate(['answers' => ['array'], 'answers.*' => ['nullable', 'string', 'max:3000']])['answers'];
        if (! $request->boolean('send')) {
            return $this->step(fn () => $this->applying->saveAnswers($application, $answers), 'Your answers are saved.');
        }
        $this->mine($request, $application, true);

        return $this->step(function () use ($application, $answers) {
            $this->applying->saveAnswers($application, $answers);
            $this->applying->sendAnswers($application);
        }, 'Your new version is with GMU.');
    }

    // ── Applying to the donor ────────────────────────────────────────────────

    /** Everything the lead needs in one download: the approved versions and the signed letter. */
    public function everything(Request $request, A $application)
    {
        $this->mine($request, $application);
        abort_unless(in_array($application->status, [A::READY, A::APPLIED], true) && ! $application->isConsortium(), 404);
        $files = collect([...array_keys(A::FILES), 'letter'])->map(fn ($kind) => $application->file($kind))->filter(fn ($f) => $f && GrantFiles::exists($f->path));
        abort_if($files->isEmpty(), 404);

        $zip = ZipFile::make($files->mapWithKeys(fn (DonorFile $f) => [(A::FILES[$f->kind] ?? 'Letter of support') . '.' . pathinfo($f->name, PATHINFO_EXTENSION) => Storage::disk(GrantFiles::DISK)->get($f->path)])->all());

        return response()->streamDownload(fn () => print $zip, $application->reference() . '.zip', ['Content-Type' => 'application/zip']);
    }

    public function applied(Request $request, A $application)
    {
        $this->mine($request, $application, true);

        return $this->step(fn () => $this->applying->applied($application), 'Well done. GMU has been told that it is with the donor.');
    }
}
