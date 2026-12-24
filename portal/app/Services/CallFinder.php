<?php

namespace App\Services;

use App\Models\Donor;
use App\Models\FinderRun;
use App\Models\FoundCall;
use App\Models\FundingCall;
use App\Models\User;
use App\Mail\SeedGrantNotice;
use App\Support\NotificationLook;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * The call finder (the owner, 22 Dec 2026). The search itself runs outside the portal, every day on
 * the owner's Claude subscription, and hands its new calls over by a private link
 * (FoundCallsLinkController); GMU can also upload them as a file. The portal then checks every call itself: a deadline still ahead, not one GMU already has, a link
 * that opens, and the funder's own words, which must show the value and really be on the funder's
 * page (CallPages). What passes waits for GMU on its dashboard; nothing reaches staff until GMU
 * posts it. The portal never calls the Claude API for this.
 *
 * Opening the funders' pages takes minutes, so an upload is only stored; check() works through it
 * once the page has been answered, and the scheduler carries on with one that was cut short.
 */
class CallFinder
{
    /** What a call in the file may say; anything else in it is ignored. */
    private const TEXTS = ['title', 'funder', 'link', 'reference', 'opens', 'deadline', 'deadline_quote', 'amount', 'currency', 'amount_quote',
        'per_institution', 'per_institution_count', 'per_institution_quote', 'stages', 'loi_deadline', 'stages_quote',
        'can_nimr_apply', 'eligibility', 'eligibility_quote', 'what_it_funds', 'why_it_fits', 'theme'];

    /** The most calls one file may hold. */
    public const MOST = 100;

    public function __construct(private Notifier $notifier, private CallPages $pages) {}

    /**
     * What GMU's pages show of the finder: whether this person can upload found calls, whether an
     * upload is being checked, how the last one ended, and how many calls wait.
     */
    public static function forGmu(User $user): array
    {
        $gmu = config('gmu.call_finder') && $user->can('create', FundingCall::class);

        return [
            'canUpload'   => $gmu,
            'checkingNow' => $gmu && FinderRun::underWay()->exists(),
            'lastRun'     => $gmu ? FinderRun::whereNotNull('finished_at')->latest('id')->first() : null,
            'foundCount'  => $gmu ? FoundCall::waiting()->count() : 0,
        ];
    }

    /** The calls in an uploaded file, or null when it is not a file of found calls. */
    public static function read(string $json): ?array
    {
        $calls = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', $json), true)['calls'] ?? null;

        return is_array($calls) && $calls && array_is_list($calls) && array_filter($calls, 'is_array') === $calls ? $calls : null;
    }

    /** Checks a run once the page or the search has had its answer, since the funders' pages take minutes. */
    public static function checkAfterResponse(FinderRun $run): void
    {
        dispatch(function () use ($run) {
            set_time_limit(0);
            app(self::class)->check($run);
        })->afterResponse();
    }

    /** Checks an upload, call by call. Each is taken off the list once done, so one cut short goes on where it stopped. */
    public function check(FinderRun $run): FinderRun
    {
        if (! $run->claim()) {
            return $run; // done, or being checked already
        }

        try {
            while ($calls = $run->calls ?? []) {
                $call = array_shift($calls);
                try {
                    $this->take($call, $run);
                } catch (\Throwable $e) {
                    Log::warning('Found call not read', ['run' => $run->id, 'reason' => $e->getMessage()]);
                    $this->leaveOut($run, is_scalar($call['title'] ?? null) ? (string) $call['title'] : '', '', 'the portal could not read it');
                }
                $run->update(['calls' => $calls]);
            }
            $run->update(['status' => 'done', 'finished_at' => now(), 'calls' => null]);
        } catch (\Throwable $e) {
            Log::error('Checking found calls failed', ['run' => $run->id, 'error' => $e->getMessage()]);
            $run->update(['status' => 'failed', 'finished_at' => now(), 'error' => mb_substr($e->getMessage(), 0, 1000)]);
        }
        $this->tellGmu($run);

        return $run;
    }

    private function leaveOut(FinderRun $run, string $title, string $link, string $reason): void
    {
        $run->update(['filtered' => [...($run->filtered ?? []), ['title' => $title ?: '(no title)', 'link' => $link, 'reason' => $reason]]]);
    }

    /**
     * The portal's checks on one call: it is kept for GMU, or left out with the reason. The file
     * comes from outside, so nothing in it is taken on trust.
     */
    public function take(array $in, FinderRun $run): void
    {
        $sources = is_array($in['sources'] ?? null) ? $in['sources'] : [];
        $in = array_filter(array_intersect_key($in, array_flip(self::TEXTS)), 'is_scalar');
        $run->increment('found');
        $title = trim((string) ($in['title'] ?? ''));
        $link = trim((string) ($in['link'] ?? ''));
        $deadline = $this->date($in['deadline'] ?? '');
        $stages = in_array($in['stages'] ?? '', ['one', 'letter_of_intent_first'], true) ? $in['stages'] : 'not_stated';
        $loi = $stages === 'letter_of_intent_first' ? $this->date($in['loi_deadline'] ?? '') : null;

        $reason = match (true) {
            $title === '' => 'it has no title',
            (bool) preg_match('/\bfellowships?\b/iu', $title) => 'it is a fellowship',   // GMU takes funding calls only (24 Dec 2026)
            (bool) preg_match('/\bprizes?\b/iu', $title) => 'it is a prize',
            ! filter_var($link, FILTER_VALIDATE_URL) || ! preg_match('#^https?://#i', $link) => 'its link is not a web address',
            ! $deadline => 'its deadline is not stated',
            $deadline->copy()->endOfDay()->isPast() => 'its deadline has passed',
            $loi?->copy()->endOfDay()->isPast() => 'its first stage has closed',
            default => $this->alreadyHave($link, $title, $deadline, $run) ?? match ($this->pages->open($link)['state']) {
                'gone' => 'its link leads to no page',
                'private' => 'its link is not a public web page',
                default => null,
            },
        };
        if ($reason) {
            $this->leaveOut($run, $title, $link, $reason);

            return;
        }

        $amount = preg_replace('/[^0-9.]/', '', (string) ($in['amount'] ?? ''));
        $currency = strtoupper(trim((string) ($in['currency'] ?? '')));
        $limit = in_array($in['per_institution'] ?? '', ['no_limit', 'limited'], true) ? $in['per_institution'] : 'not_stated';
        $count = $limit === 'limited' ? max(1, (int) ($in['per_institution_count'] ?? 1)) : null;
        $apply = ($in['can_nimr_apply'] ?? '') === 'yes' ? 'yes' : 'check';
        $funder = trim((string) ($in['funder'] ?? ''));

        $sources = array_values(array_filter($sources, fn ($s) => is_string($s) && filter_var($s, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $s)));
        $opens = $this->pages->open($link)['state'] === 'open';
        $read = array_filter(array_map(fn ($url) => $this->pages->open($url)['text'], array_slice(array_unique([$link, ...$sources]), 0, 5)));

        // A fact is confirmed only when the words show its value and are on a page the portal read
        // itself; otherwise "why" tells GMU what to look at.
        $fact = function (string $value, mixed $quote, bool $shows, string $unless = 'These words do not show the value.') use ($read) {
            $quote = trim((string) $quote);
            $why = match (true) {
                $quote === '' => 'The funder’s words were not found.',
                ! $shows => $unless,
                ! $read => 'The portal could not read the funder’s page. Open it and compare these words.',
                ! collect($read)->contains(fn ($page) => CallPages::shows($page, $quote)) => 'The portal did not find these words on the funder’s page. Open it and compare.',
                default => null,
            };

            return ['value' => $value, 'quote' => $quote, 'confirmed' => $why === null, 'why' => $why];
        };
        $quote = fn (string $name) => trim((string) ($in[$name . '_quote'] ?? ''));

        $facts = [
            'link' => ['value' => (string) parse_url($link, PHP_URL_HOST), 'quote' => '', 'confirmed' => $opens, 'why' => $opens ? null : 'The portal could not open this page. Check that the link works.'],
            'deadline' => $fact($deadline->format('j M Y'), $quote('deadline'), $this->showsDate($quote('deadline'), $deadline)),
            'amount' => $fact($amount !== '' ? trim($currency . ' ' . number_format((float) $amount)) : 'Not stated', $quote('amount'),
                $amount !== '' && $this->showsAmount($quote('amount'), (float) $amount)),
            'per_institution' => $fact(match ($limit) { 'limited' => $count . ' per institution', 'no_limit' => 'No limit', default => 'Not stated' },
                $quote('per_institution'), $limit !== 'not_stated'),
            'stages' => $fact(match ($stages) { 'letter_of_intent_first' => 'Letter of intent first' . ($loi ? ', by ' . $loi->format('j M Y') : ''), 'one' => 'One stage', default => 'Not stated' },
                $quote('stages'), $stages === 'one' || ($stages === 'letter_of_intent_first' && (bool) preg_match('/letter of intent|\bLOI\b|pre-?proposal|concept note|expression of interest|outline/i', $quote('stages')) && (! $loi || $this->showsDate($quote('stages'), $loi)))),
            'eligibility' => $fact(trim((string) ($in['eligibility'] ?? '')) ?: 'Not stated', $quote('eligibility'), $apply === 'yes', 'A condition here needs GMU to confirm that NIMR qualifies.'),
        ];

        FoundCall::create([
            'finder_run_id'         => $run->id,
            'title'                 => mb_substr($title, 0, 255),
            'funder'                => mb_substr($funder ?: 'Not stated', 0, 255),
            'donor_id'              => $this->donor($funder)?->id,
            'link'                  => mb_substr($link, 0, 500),
            'reference'             => mb_substr(trim((string) ($in['reference'] ?? '')), 0, 100) ?: null,
            'opens'                 => $this->date($in['opens'] ?? ''),
            'deadline'              => $deadline,
            'amount'                => $amount !== '' ? (float) $amount : null,
            'currency'              => preg_match('/^[A-Z]{3}$/', $currency) ? $currency : null,
            'per_institution'       => $limit,
            'per_institution_count' => $count,
            'stages'                => $stages,
            'loi_deadline'          => $loi,
            'can_nimr_apply'        => $apply,
            'eligibility'           => trim((string) ($in['eligibility'] ?? '')) ?: null,
            'what_it_funds'         => trim((string) ($in['what_it_funds'] ?? '')) ?: null,
            'why_it_fits'           => trim((string) ($in['why_it_fits'] ?? '')) ?: null,
            'theme'                 => mb_substr(trim((string) ($in['theme'] ?? '')), 0, 255) ?: null,
            'facts'                 => $facts,
            'sources'               => $sources,
        ]);
        $run->increment('kept');
    }

    /**
     * Why a call is not new to GMU, or null when it is. The same title is the same call while the
     * one GMU has is still open; after that it is a new round. One page can list several calls, so
     * the same link under another title is the same call only when the deadline is the same too and
     * it came in an earlier file.
     */
    private function alreadyHave(string $link, string $title, Carbon $deadline, FinderRun $run): ?string
    {
        $key = FoundCall::normalise($link);
        $name = mb_strtolower($title);
        $titled = fn ($c) => mb_strtolower(trim($c->title)) === $name && ! $c->deadline?->copy()->endOfDay()->isPast();
        $listed = fn ($c) => $c->link && FoundCall::normalise($c->link) === $key && $c->deadline?->isSameDay($deadline)
            && ! ($c instanceof FoundCall && $c->finder_run_id === $run->id);
        $posted = FundingCall::get(['id', 'title', 'link', 'deadline']);
        $found = FoundCall::latest('id')->get(['id', 'title', 'link', 'deadline', 'status', 'finder_run_id']);
        $has = $posted->first($titled) ?? $found->first($titled) ?? $posted->first($listed) ?? $found->first($listed);

        return match (true) {
            $has === null => null,
            $has instanceof FundingCall => 'GMU has already posted it',
            $has->status === 'dismissed' => 'GMU dismissed it before',
            default => 'it is already waiting for GMU',
        };
    }

    private function donor(string $funder): ?Donor
    {
        $name = mb_strtolower(trim($funder));

        return $name === '' ? null : Donor::get(['id', 'name', 'acronym'])
            ->first(fn ($d) => mb_strtolower($d->name) === $name || ($d->acronym && mb_strtolower($d->acronym) === $name));
    }

    private function date(mixed $value): ?Carbon
    {
        $value = trim((string) $value);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            return Carbon::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }
    }

    /** The quote shows the date: its year, and its day beside its month, in words or numbers. */
    private function showsDate(string $quote, Carbon $date): bool
    {
        if ($quote === '' || ! str_contains($quote, $date->format('Y'))) {
            return false;
        }
        if (str_contains($quote, $date->format('Y-m-d')) || str_contains($quote, $date->format('d/m/Y')) || str_contains($quote, $date->format('j/n/Y'))) {
            return true;
        }
        $month = '(?:' . $date->format('F') . '|' . $date->format('M') . ')';
        $day = $date->format('j');

        return (bool) preg_match('/\b0?' . $day . '(?:st|nd|rd|th)?\s+(?:of\s+)?' . $month . '\b|\b' . $month . '\.?\s+0?' . $day . '(?:st|nd|rd|th)?\b/i', $quote);
    }

    /** The quote shows the amount, written out in full or in thousands or millions. */
    private function showsAmount(string $quote, float $amount): bool
    {
        $digits = preg_replace('/(?<=\d)[,\s\x{202F}\x{00A0}](?=\d{3})/u', '', $quote);
        $whole = number_format($amount, 0, '.', '');
        if (preg_match('/(?<![\d.])' . preg_quote($whole, '/') . '(?![\d])/', $digits)) {
            return true;
        }
        foreach ([1_000_000 => 'million|m\b', 1_000 => 'thousand|k\b'] as $unit => $words) {
            if ($amount >= $unit && fmod($amount, $unit / 100) == 0) {
                $short = rtrim(rtrim(number_format($amount / $unit, 2, '.', ''), '0'), '.');
                if (preg_match('/(?<![\d.])' . preg_quote($short, '/') . '\s*(?:' . $words . ')/i', $digits)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** GMU hears what was new, in the portal and by email; if nothing was, only the person who uploaded the file, if one did. */
    private function tellGmu(FinderRun $run): void
    {
        $left = $this->leftOut($run);
        if ($run->status === 'failed') {
            $this->tell($run, 'finder_failed', 'The found calls were not all checked',
                'The portal stopped before it had checked every call. Those it had checked are on the dashboard. ' . ($run->requested_by
                    ? 'Upload the same file again for the rest: calls GMU already has are skipped.' : 'The next daily search brings the rest again.'));

            return;
        }
        if ($run->kept === 0) {
            if (! $run->requestedBy) {
                return; // the daily search brought nothing new: the pages show that it ran
            }
            $this->tell($run, 'calls_found', 'No new calls in the file', 'The portal has checked the file and found no new call to add.' . $left, $run->requestedBy);

            return;
        }

        $calls = $run->foundCalls()->get()->sortBy(fn ($c) => $c->firstDeadline())->values();
        $list = $calls->take(5)->map(fn ($c) => '"' . $c->title . '" (' . $c->funder . ', ' . ($c->loi_deadline ? 'first stage closes ' : 'closes ') . $c->firstDeadline()->format('j M Y') . ')')->implode('; ');
        $this->tell($run, 'calls_found',
            $run->kept === 1 ? 'The call finder found 1 new call' : "The call finder found {$run->kept} new calls",
            sprintf('The search found %s%s. Read each call and check its facts on the funder’s page; it can be posted once all are checked, or dismissed with a reason. Staff see nothing until GMU posts it.%s',
                $list, $calls->count() > 5 ? ', and ' . ($calls->count() - 5) . ' more' : '', $left));
    }

    /** " Left out: 2 because its deadline has passed; ..." or nothing. */
    private function leftOut(FinderRun $run): string
    {
        $why = collect($run->filtered ?? [])->countBy('reason')->map(fn ($n, $reason) => $n === 1 ? "1 because {$reason}" : "{$n}, each because {$reason}")->implode('; ');

        return $why ? " Left out: {$why}." : '';
    }

    /** The same words in the portal and by email, to GMU or to the one person given. */
    private function tell(FinderRun $run, string $type, string $title, string $message, ?User $only = null): void
    {
        $only ? $this->notifier->send($only, $type, $title, $message, $run) : $this->notifier->gmuOffice($type, $title, $message, $run);

        $people = $only ? collect([$only]) : User::holding(['coordinator', 'planning_officer'])->where('is_active', true)->get();
        foreach ($people->filter(fn (User $user) => $user->is_active && filled($user->email)) as $user) {
            try {
                Mail::to($user->email)->send(new SeedGrantNotice(
                    $user->name, $title, $message,
                    (string) NotificationLook::url($type, $user, null),
                    'Call finder',
                    NotificationLook::button($type, $user, null),
                    ['kicker' => $run->kept || $run->status === 'failed' ? 'Action needed' : 'Update'] + SeedGrantNotice::KINDS['gmu'],
                    [['Received', $run->started_at->format('j M Y H:i')], ['Calls received', (string) $run->found], ['New for GMU', (string) $run->kept]],
                    NotificationLook::why($type, $user, null),
                ));
            } catch (\Throwable $e) {
                Log::warning('Call finder email not sent', ['type' => $type, 'user_id' => $user->id, 'reason' => $e->getMessage()]);
            }
        }
    }
}
