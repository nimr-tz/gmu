<?php

namespace App\Services\DonorFunding;

use App\Models\CallTip;
use App\Models\DonorApplication as A;
use App\Models\DonorComment;
use App\Models\DonorFile;
use App\Models\DonorPerson;
use App\Models\DonorReview;
use App\Models\FundingCall;
use App\Models\GmuNotification;
use App\Models\RegularCall;
use App\Models\User;
use App\Support\Days;
use App\Support\DonorNotice;
use App\Support\DonorTime;
use App\Support\GrantFiles;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Applying for donor funding, as agreed with the owner on 24 Dec 2026. It owns every status change
 * of a DonorApplication and every message about it; controllers only call it.
 *
 *   A lead chooses a team and writes the draft; two reviewers comment (they never decide); GMU
 *   passes all the comments on together; the lead answers each one; GMU checks and sends it to the
 *   DRCP, then the DG; GMU adds the signed letter; the lead applies on the donor's site.
 *   A consortium goes to GMU only: GMU checks NIMR's part, and nothing else.
 *
 * GMU never chooses between two people who want to lead: they agree, or the DRCP settles it.
 */
class Applying
{
    // ── Calls staff tell GMU about ───────────────────────────────────────────

    public function tell(User $user, string $link): CallTip
    {
        $by = CarbonImmutable::today();
        for ($left = 2; $left > 0;) {
            $by = $by->addDay();
            $left -= $by->isWeekend() ? 0 : 1;
        }
        $tip = CallTip::create(['user_id' => $user->id, 'link' => $link, 'answer_by' => $by]);
        $this->notify($this->gmu(), 'donor_tip', 'A colleague told us about a call', $user->name . ' saw a call on ' . $tip->host() . ' that is not in the portal. Please check it and tell them by ' . $this->day($by) . ', whether you post it or not.', $tip, [['Answer by', $this->day($by)]]);

        return $tip;
    }

    /** GMU's answer: posted as this call, or why not. The person hears either way. */
    public function answerTip(CallTip $tip, User $by, ?FundingCall $call, ?string $why): void
    {
        $tip->update(['status' => $call ? 'posted' : 'declined', 'funding_call_id' => $call?->id, 'answer' => $why, 'answered_by' => $by->id, 'answered_at' => now()]);
        $this->notify($tip->user, 'donor_tip_answer', $call ? 'The call you told us about is posted' : 'The call you told us about was not posted',
            $call ? 'Thank you. "' . $call->title . '" is now open to all staff, and you can apply like everyone else.' : "Thank you for telling us about the call on {$tip->host()}. GMU did not post it.\n\n" . $why, $tip);
    }

    // ── Starting ─────────────────────────────────────────────────────────────

    /** They lead. Their team is asked to agree, or staff are told who they need. */
    public function lead(User $lead, FundingCall|RegularCall $call, ?CarbonInterface $closes = null, array $team = [], ?array $request = null): A
    {
        $closes ??= $call instanceof FundingCall ? $call->deadline : null;
        if (! $closes || Days::isPast($closes)) {
            throw new DomainException('This call has closed.');
        }
        $column = $call instanceof FundingCall ? 'funding_call_id' : 'regular_call_id';
        if ($call instanceof FundingCall && $call->applications()->where('lead_id', $lead->id)->running()->exists()) {
            throw new DomainException('You are already applying for this call.');
        }

        $a = DB::transaction(function () use ($lead, $call, $closes, $column, $team, $request) {
            $time = DonorTime::between(today(), $closes);
            $a = A::create([$column => $call->id, 'lead_id' => $lead->id, 'call_title' => $call->title, 'link' => $call->link,
                'donor_name' => $call instanceof FundingCall ? $call->donor?->name : $call->donor_name, 'currency' => ($call instanceof FundingCall ? $call->currency : null) ?: 'USD',
                'status' => A::TEAM, 'started_on' => today(), 'closes_on' => $closes, 'due_on' => $time->dates['team']]);
            if ($request) {
                $a->request()->create($request);
            }

            return $a;
        });
        User::whereIn('id', $team)->where('id', '!=', $lead->id)->get()->each(fn (User $user) => $this->ask($a, $user));

        $time = $a->time();
        $this->notify($this->gmu(), 'donor_lead', $lead->name . ' is applying to a donor call', $lead->name . ' is leading an application to "' . $a->call_title . '".'
            . ($time->isShort() ? "\n\nOnly {$time->days} days are left before the donor closes, so the reviewers and approvers will have very little time. Please speak to them today." : '')
            . ($call instanceof FundingCall && $call->hasTooMany() ? "\n\nThe donor accepts " . $call->applications_allowed . ' from NIMR, and ' . $call->leads()->count() . ' people now want to lead. Please bring them together.' : ''),
            $a, [['Donor closes', $this->day($a->closes())], ['Days left', (string) $time->days]]);

        return $a;
    }

    /** In a consortium another institution leads: only GMU ever sees it. */
    public function consortium(User $user, array $data, ?FundingCall $call = null, ?array $request = null): A
    {
        $a = DB::transaction(function () use ($user, $data, $call, $request) {
            $closes = CarbonImmutable::parse($data['closes_on']);
            $a = A::create($data + ['route' => 'consortium', 'funding_call_id' => $call?->id, 'lead_id' => $user->id, 'donor_name' => $call?->donor?->name,
                'currency' => $call?->currency ?: 'USD', 'status' => A::PART, 'started_on' => today(), 'due_on' => DonorTime::consortium(today(), $closes)['part']]);
            if ($request) {
                $a->request()->create($request);
            }

            return $a;
        });
        $this->notify($this->gmu(), 'donor_part', $user->name . ' is in a consortium', $user->name . ' is in a consortium led by ' . $a->consortium_lead . ', for "' . $a->call_title . "\".\n\nThis is only for GMU. Please do not post the call or share it with other staff.", $a, [['Donor closes', $this->day($a->closes())]]);

        return $a;
    }

    /** They want to join whoever leads; the lead sees what they bring. */
    public function offerToCall(User $user, FundingCall $call, string $brings): void
    {
        DonorPerson::updateOrCreate(['funding_call_id' => $call->id, 'donor_application_id' => null, 'user_id' => $user->id], ['state' => 'offered', 'brings' => $brings]);
        $call->leads()->where('status', A::TEAM)->with('lead')->get()->each(fn (A $a) => $this->tellOffer($a, $user));
    }

    // ── The team ─────────────────────────────────────────────────────────────

    /** The lead asks a colleague to join. */
    public function ask(A $a, User $user, ?string $part = null): void
    {
        if ($a->involves($user)) {
            throw new DomainException($user->name . ' is already on this team or has been asked.');
        }
        $a->people()->create(['user_id' => $user->id, 'state' => 'asked', 'part' => $part]);
        $a->load('people');
        $this->notify($user, 'donor_asked', $a->lead->name . ' would like you on their team', $a->lead->name . ' is applying to ' . ($a->donor_name && ! $a->isConsortium() ? $a->donor_name . ' for "' . $a->call_title . '"' : 'a donor') . ' and would like you to join. Please say yes or no by ' . $this->day($a->due_on ?? $a->closes()) . '.', $a);
    }

    public function answerAsk(DonorPerson $person, bool $yes): void
    {
        $person->update(['state' => $yes ? 'on' : 'no']);
        $a = $person->application;
        $this->notify($a->lead, 'donor_team', $person->user->name . ($yes ? ' joined your team' : ' cannot join your team'), $yes ? 'They can now read and upload the documents with you.' : 'You can ask someone else, or tell staff who you need.', $a);
    }

    /** What the lead needs, for every staff member to see. */
    public function needPeople(A $a, array $request): void
    {
        $a->request()->updateOrCreate([], $request + ['closed_at' => null]);
    }

    public function offer(A $a, User $user, string $brings): void
    {
        if ($a->involves($user)) {
            throw new DomainException('You have already offered, or are on this team.');
        }
        $a->people()->create(['user_id' => $user->id, 'state' => 'offered', 'brings' => $brings]);
        $this->tellOffer($a, $user);
    }

    private function tellOffer(A $a, User $user): void
    {
        $this->notify($a->lead, 'donor_offer', $user->name . ' offered to join your team', 'Read what they bring, then add them if they fit.', $a);
    }

    /** GMU suggests people when nobody has offered; the lead still chooses. */
    public function suggest(A $a, User $user, ?string $why): void
    {
        if ($a->involves($user)) {
            throw new DomainException($user->name . ' is already on this team or has offered.');
        }
        $a->people()->create(['user_id' => $user->id, 'state' => 'suggested', 'brings' => $why]);
        $this->notify($a->lead, 'donor_offer', 'GMU suggests someone for your team', 'GMU suggests ' . $user->name . '. If they fit, ask them to join.', $a);
    }

    /** The lead picks from the offers. Someone GMU suggested is asked first; someone who offered is on the team. */
    public function pick(A $a, DonorPerson $person): void
    {
        if ($person->state === 'suggested') {
            $user = $person->user;
            $person->delete();
            $a->load('people');
            $this->ask($a, $user);

            return;
        }
        $person->update(['donor_application_id' => $a->id, 'state' => 'on']);
        $this->notify($person->user, 'donor_team', 'You are on the team', $a->lead->name . ' added you to the team for "' . $a->call_title . '". You can now read and upload the documents.', $a);
    }

    /** The team is complete: the draft starts, and everyone who offered and was not picked is told. */
    public function startDraft(A $a): void
    {
        $this->from($a, A::TEAM);
        $left = $a->offers()->where('donor_application_id', $a->id)->where('state', 'offered');
        $left->each(function (DonorPerson $p) use ($a) {
            $p->update(['state' => 'no']);
            $this->notify($p->user, 'donor_offer_closed', 'The team is complete', 'Thank you for offering to join the team for "' . $a->request?->topic . '". The team is now complete. Other teams may need your skills.', $a);
        });
        $a->request?->update(['closed_at' => now()]);
        $this->move($a, A::DRAFT, $a->time()->dates['draft']);
    }

    // ── A new lead ───────────────────────────────────────────────────────────

    /** The lead cannot go on: a teammate is asked, or GMU looks for someone. */
    public function handOver(A $a, ?User $to): void
    {
        if ($to === null) {
            $a->update(['needs_lead_at' => now(), 'next_lead_id' => null]);
            $this->notify($this->gmu(), 'donor_help', 'An application needs a new lead', $a->lead->name . ' can no longer lead "' . $a->name() . '", and nobody on the team can take over. Please find someone who can.', $a);

            return;
        }
        $a->update(['next_lead_id' => $to->id]);
        $this->notify($to, 'donor_asked', $a->lead->name . ' asks you to take over as lead', $a->lead->name . ' can no longer lead "' . $a->name() . '" and asks you to. You lead as soon as you agree; GMU then checks that you qualify.', $a);
    }

    public function answerHandOver(A $a, User $user, bool $yes): void
    {
        $before = $a->lead;
        if (! $yes) {
            $a->update(['next_lead_id' => null]);
            $this->notify($a->needs_lead_at ? $this->gmu() : $before, 'donor_team', $user->name . ' cannot take over as lead', 'Please ask someone else.', $a);

            return;
        }
        DB::transaction(function () use ($a, $user, $before) {
            $a->people()->where('user_id', $user->id)->delete();
            $a->people()->create(['user_id' => $before->id, 'state' => 'on', 'part' => 'Led it before']);
            $a->update(['lead_id' => $user->id, 'next_lead_id' => null, 'needs_lead_at' => null, 'lead_unchecked_at' => now()]);
        });
        $a->refresh();
        $this->notify($before, 'donor_team', $user->name . ' now leads', 'You stay on the team for "' . $a->name() . '".', $a);
        $this->notify($this->gmu(), 'donor_help', 'Please check a new lead', $user->name . ' now leads "' . $a->name() . '". Please check that they meet the donor’s rules for a lead.', $a);
    }

    public function leadChecked(A $a): void
    {
        $a->update(['lead_unchecked_at' => null]);
        $this->notify($a->lead, 'donor_team', 'GMU has checked that you can lead', 'You meet the donor’s rules for a lead. Carry on with the application.', $a);
    }

    // ── More leads than the donor accepts ────────────────────────────────────

    public function inviteLeads(FundingCall $call): void
    {
        $call->forceFill(['leads_invited_at' => now()])->save();
        $leads = $call->leads()->with('lead')->get();
        $leads->each(fn (A $a) => $this->notify($a->lead, 'donor_meet', 'GMU would like to bring you together', 'The donor accepts ' . $call->applications_allowed . ' from NIMR for "' . $call->title . '", and more than one of you would like to lead. GMU will meet you together so you can agree on one lead. The other joins the team.', $a));
    }

    /** They cannot agree: the DRCP settles it. */
    public function leadsToDrcp(FundingCall $call): void
    {
        $call->forceFill(['leads_to_drcp_at' => now()])->save();
        $this->notify(User::holding(['drcp'])->where('is_active', true)->get(), 'donor_choose', 'Please settle who leads', 'More people want to lead for "' . $call->title . '" than the donor accepts, and they could not agree. GMU asks you to decide.', $call);
    }

    /** What was agreed, or the DRCP settled: this one leads, and each other lead joins their team. */
    public function settleLead(FundingCall $call, A $winner): void
    {
        DB::transaction(function () use ($call, $winner) {
            $call->leads()->where('id', '!=', $winner->id)->with('lead', 'people')->get()->each(function (A $a) use ($winner) {
                $a->update(['status' => A::CLOSED, 'due_on' => null]);
                $a->request?->update(['closed_at' => now()]);
                foreach ([$a->lead_id, ...$a->team()->pluck('user_id')] as $id) {
                    if ($id !== $winner->lead_id && ! $winner->people()->where('user_id', $id)->where('state', 'on')->exists()) {
                        $winner->people()->create(['user_id' => $id, 'state' => 'on', 'part' => $id === $a->lead_id ? 'Co-lead' : null]);
                    }
                }
                $this->notify($a->lead, 'donor_team', $winner->lead->name . ' leads for NIMR', 'You are on the team as co-lead for "' . $winner->call_title . '".', $winner);
            });
            $call->forceFill(['leads_invited_at' => null, 'leads_to_drcp_at' => null])->save();
        });
        $this->notify($winner->lead, 'donor_team', 'You lead for NIMR', 'You lead the application to "' . $winner->call_title . '". The others are on your team.', $winner);
    }

    // ── The draft and the reviews ────────────────────────────────────────────

    public function upload(A $a, User $by, string $kind, UploadedFile $file): DonorFile
    {
        return $a->files()->create(['kind' => $kind, 'version' => ($a->file($kind)?->version ?? 0) + 1, 'uploaded_by' => $by->id,
            'path' => GrantFiles::store($file, 'donor-applications/' . $a->id), 'name' => $file->getClientOriginalName()]);
    }

    public function sendDraft(A $a): void
    {
        $this->from($a, A::DRAFT);
        $this->complete($a);
        $this->move($a, A::GMU, $a->time()->due('reviews')->min(CarbonImmutable::today()->addDays(2)));
        $this->notify($this->gmu(), 'donor_draft', 'A draft is ready for review', $a->lead->name . ' sent the draft of "' . $a->name() . '". Please choose the two reviewers.', $a, [['Donor closes', $this->day($a->closes())]]);
    }

    /** @param array<string, User> $people kind => reviewer */
    public function sendToReviewers(A $a, array $people): void
    {
        $this->from($a, A::GMU);
        foreach ($people as $user) {
            $this->mayReview($a, $user);
        }
        if (collect($people)->pluck('id')->unique()->count() < count(DonorReview::KINDS)) {
            throw new DomainException('Choose two different people.');
        }
        $due = $a->time()->due('reviews');
        DB::transaction(function () use ($a, $people, $due) {
            foreach ($people as $kind => $user) {
                $a->reviews()->create(['reviewer_id' => $user->id, 'kind' => $kind, 'due_on' => $due]);
            }
            $this->move($a, A::REVIEWING, $due);
        });
        $a->load('reviews.reviewer')->reviews->each(fn (DonorReview $r) => $this->tellReviewer($r));
    }

    public function replaceReviewer(DonorReview $review, User $user): void
    {
        $a = $review->application;
        $this->from($a, A::REVIEWING);
        $this->mayReview($a, $user);
        if ($a->reviewers()->contains('reviewer_id', $user->id)) {
            throw new DomainException($user->name . ' already reviews this proposal.');
        }
        if ($review->left_at === null) {
            $review->update(['left_at' => now(), 'left_why' => 'Replaced by GMU']);
            $this->notify($review->reviewer, 'donor_review_ended', 'You no longer need to review this proposal', 'GMU has asked someone else to comment on "' . $a->name() . '". There is nothing more for you to do.', $review);
        }
        $due = $a->time()->due('reviews');
        $new = $a->reviews()->create(['reviewer_id' => $user->id, 'kind' => $review->kind, 'due_on' => $due]);
        $a->update(['due_on' => $due]);
        $this->tellReviewer($new);
    }

    public function remindReviewer(DonorReview $review): void
    {
        $this->notify($review->reviewer, 'donor_review', 'GMU is waiting for your comments', 'Please send your comments on "' . $review->application->name() . '"' . ($review->isLate() ? '. They were due on ' : ' by ') . $this->day($review->due_on) . '.', $review);
    }

    private function tellReviewer(DonorReview $review): void
    {
        $this->notify($review->reviewer, 'donor_review', 'Please comment on a proposal', 'GMU asks you to read "' . $review->application->name() . '" and say what needs improving in the ' . strtolower($review->kindName()) . '. You only comment; GMU decides. The team never sees your name.', $review, [['Comments due', $this->day($review->due_on)]]);
    }

    /** Saved as they write. GMU sees nothing until they send them all. */
    public function saveComments(DonorReview $review, array $texts): void
    {
        if (! $review->isOpen()) {
            throw new DomainException('Your comments have already gone to GMU.');
        }
        DB::transaction(function () use ($review, $texts) {
            $review->comments()->delete();
            foreach (array_values(array_filter(array_map('trim', $texts))) as $i => $body) {
                $review->comments()->create(['position' => $i, 'body' => $body]);
            }
        });
    }

    public function sendComments(DonorReview $review): void
    {
        if (! $review->isOpen() || ! $review->comments()->exists()) {
            throw new DomainException('Write at least one comment before you send.');
        }
        $review->update(['sent_at' => now()]);
        $a = $review->application->load('reviews');
        if ($a->allCommented()) {
            $a->update(['due_on' => today()->addDay()]);
            $this->notify($this->gmu(), 'donor_comments_in', 'Both reviewers have commented', 'The comments on "' . $a->name() . '" are in. Please read them and send them to ' . $a->lead->name . '.', $a);
        }
    }

    public function cannotReview(DonorReview $review, string $why): void
    {
        $review->update(['left_at' => now(), 'left_why' => $why]);
        $this->notify($this->gmu(), 'donor_help', $review->reviewer->name . ' cannot review a proposal', 'Please choose someone else to comment on the ' . strtolower($review->kindName()) . " of \"{$review->application->name()}\".\n\nThey said: " . $why, $review->application);
    }

    /** Every comment goes to the lead at once. GMU may go on without a reviewer who is late. */
    public function passOnComments(A $a, ?string $note): void
    {
        $this->from($a, A::REVIEWING);
        if (($n = $a->comments()->count()) === 0) {
            throw new DomainException('No reviewer has commented yet.');
        }
        $due = $a->time()->due('changes');
        DB::transaction(function () use ($a, $note, $due) {
            $a->reviewers()->whereNull('sent_at')->each(fn (DonorReview $r) => $r->update(['left_at' => now(), 'left_why' => 'GMU went on without these comments']));
            $a->forceFill(['gmu_note' => $note, 'comments_sent_at' => now()]);
            $this->move($a, A::ANSWERING, $due);
        });
        $this->notify($a->lead, 'donor_comments', 'The reviewers have commented on your proposal', 'There ' . ($n === 1 ? 'is 1 comment' : 'are ' . $n . ' comments') . ' to answer. Improve the proposal, say what you changed for each one, and send it back by ' . $this->day($due) . '.', $a, [['Send it back by', $this->day($due)]]);
    }

    /** @param array<int, ?string> $answers comment id => answer */
    public function saveAnswers(A $a, array $answers): void
    {
        $this->from($a, A::ANSWERING);
        DonorComment::whereIn('donor_review_id', $a->reviews->pluck('id'))->get()
            ->each(fn (DonorComment $c) => array_key_exists($c->id, $answers) ? $c->update(['answer' => trim((string) $answers[$c->id]) ?: null]) : null);
    }

    public function sendAnswers(A $a): void
    {
        $this->from($a, A::ANSWERING);
        $a->load('reviews.comments', 'files');
        if ($left = $a->comments()->whereNull('answer')->count()) {
            throw new DomainException('Say what you changed for every comment. ' . $left . ($left === 1 ? ' is' : ' are') . ' still empty.');
        }
        if (! $a->files->contains(fn (DonorFile $f) => $f->created_at->gte($a->comments_sent_at))) {
            throw new DomainException('Upload the new version of the proposal or the budget before you send it back.');
        }
        $a->forceFill(['answered_at' => now()]);
        $this->move($a, A::CHECKING, $a->time()->dates['up']);
        $this->notify($this->gmu(), 'donor_answered', 'A new version is ready to check', $a->lead->name . ' answered the comments on "' . $a->name() . '" and sent a new version.', $a, [['Send to the DRCP by', $this->day($a->due_on)]]);
    }

    /** Back to the lead, while the days left allow it (App\Support\DonorTime::returnDays). */
    public function sendBack(A $a, string $why): void
    {
        $this->from($a, A::CHECKING);
        $days = $a->time()->returnDays();
        if ($days === 0) {
            throw new DomainException('There is no time left to send it back. It must go to the DRCP now.');
        }
        $a->forceFill(['gmu_note' => $why, 'comments_sent_at' => now(), 'returns' => $a->returns + 1]);
        $this->move($a, A::ANSWERING, today()->addDays($days));
        $this->notify($a->lead, 'donor_comments', 'GMU asks for one more change', $why . "\n\nPlease send it back by " . $this->day($a->due_on) . ', so it can still reach the donor on time.', $a, [['Send it back by', $this->day($a->due_on)]]);
    }

    // ── Approval ─────────────────────────────────────────────────────────────

    public function sendUp(A $a): void
    {
        $this->from($a, A::CHECKING);
        if ($a->call?->hasTooMany()) {
            throw new DomainException('More people are applying than the donor accepts from NIMR. Settle who leads first.');
        }
        $a->forceFill(['sent_up_at' => now()]);
        $this->move($a, A::DRCP, $a->time()->dates['drcp']);
        $this->toApprove($a, 'drcp');
    }

    public function approve(A $a, User $by, string $level): void
    {
        $this->from($a, $level === 'drcp' ? A::DRCP : A::DG);
        if ($level === 'drcp') {
            $a->forceFill(['drcp_by' => $by->id, 'drcp_at' => now()]);
            $this->move($a, A::DG, $a->time()->dates['dg']);
            $this->toApprove($a, 'dg');
            $this->notify($a->lead, 'donor_progress', 'The DRCP approved your proposal', '"' . $a->name() . '" is now with the Director General.', $a);

            return;
        }
        $a->forceFill(['dg_by' => $by->id, 'dg_at' => now()]);
        $this->move($a, A::APPROVED, today()->addDay());
        $this->notify($this->gmu(), 'donor_approved', 'The Director General approved a proposal', 'Please add the signed letter of support for "' . $a->name() . '", then send everything to ' . $a->lead->name . '.', $a, [['Donor closes', $this->day($a->closes())]]);
        $this->notify($a->lead, 'donor_progress', 'The Director General approved your proposal', 'GMU is preparing the letter of support. You can apply as soon as you have everything.', $a);
    }

    private function toApprove(A $a, string $level): void
    {
        $this->notify(User::holding([$level])->where('is_active', true)->get(), 'donor_approval', 'A proposal waits for your approval', '"' . $a->name() . '", led by ' . $a->lead->name . ', is ready for you. The reviewers’ comments are answered.', $a, [['Please approve by', $this->day($a->due_on)], ['Donor closes', $this->day($a->closes())]]);
    }

    /** GMU sends the lead the approved versions and the signed letter. */
    public function handOut(A $a): void
    {
        $this->from($a, A::APPROVED);
        if (! $a->file('letter')) {
            throw new DomainException('Upload the signed letter of support first.');
        }
        $a->forceFill(['ready_at' => now()]);
        $this->move($a, A::READY, $a->closes());
        $this->notify($a->lead, 'donor_ready', 'You can now apply to the donor', 'Everything is approved and ready to download, with NIMR’s letter of support. Please send it on the donor’s own site by ' . $this->day($a->closes()) . '.', $a, [['Donor closes', $this->day($a->closes())]]);
    }

    public function applied(A $a): void
    {
        $this->from($a, A::READY);
        $a->forceFill(['applied_at' => now()]);
        $this->move($a, A::APPLIED, null);
        $this->notify($this->gmu(), 'donor_applied', 'An application was sent to the donor', $a->lead->name . ' sent "' . $a->name() . '"' . ($a->isConsortium() ? ' with their consortium.' : ' to ' . ($a->donor_name ?: 'the donor') . '.'), $a);
    }

    // ── A consortium: NIMR's part only ───────────────────────────────────────

    public function sendPart(A $a): void
    {
        $this->from($a, A::PART);
        $this->complete($a);
        $this->move($a, A::PART_CHECK, DonorTime::consortium($a->started_on, $a->closes())['answer']);
        $this->notify($this->gmu(), 'donor_part', 'Please check NIMR’s part', $a->lead->name . ' sent what NIMR will do and what it costs in "' . $a->call_title . '".', $a, [['Answer by', $this->day($a->due_on)]]);
    }

    public function answerPart(A $a, bool $yes, ?string $why): void
    {
        $this->from($a, A::PART_CHECK);
        $a->forceFill(['gmu_note' => $yes ? null : $why, 'ready_at' => $yes ? now() : null]);
        $this->move($a, $yes ? A::READY : A::PART, $yes ? $a->closes() : today()->addDays(2));
        $this->notify($a->lead, 'donor_part_answer', $yes ? 'NIMR can take part' : 'GMU asks for a change to NIMR’s part',
            $yes ? 'GMU checked NIMR’s part in "' . $a->call_title . '". Your consortium can apply to the donor.' : $why . "\n\nPlease send it back by " . $this->day($a->due_on) . '.', $a);
    }

    // ── Every morning ────────────────────────────────────────────────────────

    /** Late steps are told once to the person and GMU; three days before, a reminder. Nothing ever stops by itself. */
    public function remind(): int
    {
        $sent = 0;
        A::running()->with(['lead', 'call', 'reviews.reviewer', 'people'])->whereNotNull('due_on')->get()->each(function (A $a) use (&$sent) {
            $left = Days::until($a->due_on);
            $key = $a->status . $a->returns . ($left < 0 ? 'late' : 'soon');
            if ($left > 3 || $a->told_for === $key) {
                return;
            }
            $mine = in_array($a->status, [A::TEAM, A::DRAFT, A::ANSWERING, A::READY, A::PART], true);
            $who = $mine ? $a->lead : null;
            if ($left < 0) {
                $who && $this->notify($who, 'donor_reminder', 'Your application is late', 'This step of "' . $a->name() . '" was due on ' . $this->day($a->due_on) . '. Please finish it now, so there is still time before the donor closes.', $a, [['Donor closes', $this->day($a->closes())]]);
                $this->notify($this->gmu(), 'donor_late', 'A donor application is late', '"' . $a->name() . '" is late: ' . lcfirst($a->statusLabel()) . ', due on ' . $this->day($a->due_on) . '.', $a, [['Donor closes', $this->day($a->closes())]]);
            } elseif ($who) {
                $this->notify($who, 'donor_reminder', 'Your application needs you by ' . $this->day($a->due_on), 'Open "' . $a->name() . '" to see what to do next.', $a);
            }
            if ($a->status === A::REVIEWING) {
                $a->reviewers()->whereNull('sent_at')->each(fn (DonorReview $r) => $this->remindReviewer($r));
            }
            $a->updateQuietly(['told_for' => $key]);
            $sent++;
        });

        // Regular calls, two months before they usually open.
        RegularCall::with('watchers')->get()->reject->allYear()->each(function (RegularCall $call) use (&$sent) {
            $opens = $call->nextOpening();
            $from = $opens->subMonths(RegularCall::NOTICE_MONTHS);
            if (today()->lt($from)) {
                return;
            }
            foreach ($call->watchers->filter(fn (User $u) => $u->pivot->told_on === null || $u->pivot->told_on < $from->toDateString()) as $user) {
                $this->notify($user, 'donor_regular', '"' . $call->title . '" usually opens in ' . $opens->format('F'), 'You asked us to tell you. It is a good time to start preparing with ' . $call->donor_name . ' in mind.', $call);
                $call->watchers()->updateExistingPivot($user->id, ['told_on' => today()]);
                $sent++;
            }
        });

        return $sent;
    }

    // ── Shared ───────────────────────────────────────────────────────────────

    public function gmu(): Collection
    {
        return User::holding(['coordinator', 'planning_officer'])->where('is_active', true)->get();
    }

    private function from(A $a, string $status): void
    {
        if ($a->status !== $status) {
            throw new DomainException('This has already moved on. The page now shows where it stands.');
        }
    }

    private function complete(A $a): void
    {
        if ($missing = $a->load('files')->missing()) {
            throw new DomainException('Add ' . collect($missing)->join(', ', ' and ') . ' first.');
        }
    }

    private function mayReview(A $a, User $user): void
    {
        if ($a->involves($user) || ($a->funding_call_id && A::where('funding_call_id', $a->funding_call_id)->where('status', '!=', A::CLOSED)->where('lead_id', $user->id)->exists())) {
            throw new DomainException($user->name . ' is applying for this call, so they cannot review it.');
        }
    }

    private function move(A $a, string $status, ?CarbonInterface $due): void
    {
        $a->fill(['status' => $status, 'due_on' => $due, 'told_for' => null])->save();
    }

    private function day(CarbonInterface $date): string
    {
        return $date->format('j M Y');
    }

    /** One message in the portal and the same by email. */
    private function notify(User|iterable $people, string $type, string $title, string $message, Model $about, array $facts = []): void
    {
        $mails = [];
        foreach ($people instanceof User ? [$people] : $people as $user) {
            if (! $user->is_active) {
                continue;
            }
            $n = GmuNotification::create(['user_id' => $user->id, 'type' => $type, 'title' => $title, 'message' => $message, 'related_type' => $about::class, 'related_id' => $about->getKey()]);
            if (filled($user->email)) {
                $mails[] = [$user, DonorNotice::mail($n->setRelation('user', $user)->setRelation('related', $about), $facts)];
            }
        }
        $send = function () use ($mails, $type) {
            foreach ($mails as [$user, $mail]) {
                try {
                    Mail::to($user->email)->send($mail);
                } catch (Throwable $e) {
                    Log::warning('Donor funding email not sent', ['type' => $type, 'user_id' => $user->id, 'reason' => $e->getMessage()]);
                }
            }
        };
        app()->runningInConsole() ? $send() : app()->terminating($send);
    }
}
