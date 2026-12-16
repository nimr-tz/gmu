<?php

namespace App\Services;

use App\Models\Donor;
use App\Models\FinderRun;
use App\Models\FoundCall;
use App\Models\FundingCall;
use App\Models\SharedCall;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The call finder (plan of 14 Dec 2026): once a week Claude reads each donor's open-calls page
 * and searches the web for NIMR's themes, and records one fixed brief per call with the funder's
 * own words as proof of each key fact. The portal then checks every brief: a working link, a
 * deadline still ahead, not one GMU already has, and proof that shows the value. What passes
 * waits for GMU on the calls page; nothing reaches staff until GMU posts it.
 *
 * It calls the Messages API over Laravel's HTTP client, as ClaudeProvider does, so the portal
 * needs no new package.
 */
class CallFinder
{
    private const API = 'https://api.anthropic.com/v1/messages';

    /** Rounds of the conversation before the finder stops, however many calls are left. */
    private const MAX_ROUNDS = 15;

    private const SYSTEM = <<<'TXT'
You find research funding calls for the National Institute for Medical Research (NIMR), Tanzania's public health research institute, on behalf of its Grants Management Unit (GMU).

NIMR is a government research institution in sub-Saharan Africa with about a dozen research centres. It can lead a bid or join one as a partner. GMU checks every call you record before any staff member sees it, so a call you are unsure about is better recorded with its doubtful facts left empty than left out, and a call you invent costs GMU time and trust.

How to work:
- Read every donor page you are given with web_fetch, and search the web for open calls on each theme, for Africa, low- and middle-income countries, East Africa and Tanzania.
- Record each open call with the record_call tool, once per call, as soon as you have read its own page. Record only calls NIMR could apply to or join, still open, with a deadline after today.
- Every quote must be copied word for word from the funder's own page or guidelines. Never paraphrase a quote, and never fill a fact the funder does not state: leave it empty and say it is not stated.
- Dates are YYYY-MM-DD. A deadline given with a time and time zone keeps the date it falls on in the funder's own words.
- Look carefully for limits per institution: wording such as "one application per institution", "limited submission", "institutional nomination" or "pre-selected by the institution".
- Skip calls you are told GMU already has.
When you have recorded every call you found, end with one short line saying how many you recorded.
TXT;

    public function __construct(private Notifier $notifier) {}

    /** The finder runs only where donor funding is switched on and an API key is set. */
    public function isReady(): bool
    {
        return (bool) config('gmu.external_grants') && filled(config('services.anthropic.api_key'));
    }

    public function run(): FinderRun
    {
        $run = FinderRun::create(['started_at' => now(), 'status' => 'running', 'filtered' => []]);

        try {
            $this->converse($run);
            $run->update(['status' => 'done', 'finished_at' => now()]);
        } catch (\Throwable $e) {
            Log::error('Call finder failed', ['run' => $run->id, 'error' => $e->getMessage()]);
            $run->update(['status' => 'failed', 'finished_at' => now(), 'error' => mb_substr($e->getMessage(), 0, 1000)]);
        }

        $run = $run->fresh();
        $this->tellGmu($run);

        return $run;
    }

    /** The conversation with Claude: search, record briefs, answer each with what the portal made of it. */
    private function converse(FinderRun $run): void
    {
        $messages = [['role' => 'user', 'content' => $this->brief()]];
        $container = null;

        for ($round = 0; $round < self::MAX_ROUNDS; $round++) {
            $body = [
                'model'         => config('services.anthropic.finder_model', 'claude-opus-5-5'),
                'max_tokens'    => 16000,
                'thinking'      => ['type' => 'adaptive'],
                'output_config' => ['effort' => 'high'],
                // A declined request is re-run on another model within the same call.
                'fallbacks'     => 'default',
                'system'        => self::SYSTEM,
                'tools'         => $this->tools(),
                'messages'      => $messages,
            ];
            if ($container) {
                $body['container'] = $container; // the web tools' filtering keeps its workspace across rounds
            }

            $response = Http::withHeaders([
                'x-api-key'         => config('services.anthropic.api_key'),
                'anthropic-version' => '2026-10-21',
                'anthropic-beta'    => 'server-side-fallback-2026-07-01',
            ])->timeout(600)->acceptJson()->post(self::API, $body);

            if (! $response->successful()) {
                throw new \RuntimeException('The Claude API answered ' . $response->status() . ': ' . ($response->json('error.message') ?? 'no message'));
            }

            $json = $response->json();
            $run->increment('input_tokens', (int) data_get($json, 'usage.input_tokens', 0) + (int) data_get($json, 'usage.cache_read_input_tokens', 0) + (int) data_get($json, 'usage.cache_creation_input_tokens', 0));
            $run->increment('output_tokens', (int) data_get($json, 'usage.output_tokens', 0));
            $run->increment('searches', (int) data_get($json, 'usage.server_tool_use.web_search_requests', 0));
            $container = data_get($json, 'container.id', $container);

            // Claude's turn goes back unchanged, thinking and tool results included.
            $content = $json['content'] ?? [];
            $messages[] = ['role' => 'assistant', 'content' => $content];

            $stop = $json['stop_reason'] ?? null;
            if ($stop === 'refusal') {
                throw new \RuntimeException('The search was declined (' . (data_get($json, 'stop_details.category') ?? 'no reason given') . ').');
            }
            if ($stop === 'pause_turn') {
                continue; // a long run of searches paused: send it back as it is and it resumes
            }
            if ($stop !== 'tool_use') {
                return; // finished, or out of room for this round
            }

            $results = [];
            foreach ($content as $block) {
                if (($block['type'] ?? null) === 'tool_use') {
                    $results[] = [
                        'type'        => 'tool_result',
                        'tool_use_id' => $block['id'],
                        'content'     => $block['name'] === 'record_call' ? $this->take((array) $block['input'], $run) : 'Unknown tool.',
                    ];
                }
            }
            $messages[] = ['role' => 'user', 'content' => $results];
        }
    }

    /** This week's instructions: the date, the themes, the donor pages, and what GMU already has or turned down. */
    private function brief(): string
    {
        $pages = Donor::whereNotNull('calls_page')->orderBy('name')->get(['name', 'calls_page'])
            ->map(fn ($d) => "- {$d->name}: {$d->calls_page}")->implode("\n");
        $known = FundingCall::where('deadline', '>=', today())->orderBy('deadline')->get(['title', 'link'])
            ->concat(FoundCall::where('status', 'new')->get(['title', 'link']))
            ->map(fn ($c) => '- ' . $c->title . ($c->link ? " ({$c->link})" : ''))->implode("\n");
        $dismissed = FoundCall::where('status', 'dismissed')->where('decided_at', '>=', now()->subMonths(3))->latest('decided_at')->limit(15)->get(['title', 'dismiss_reason'])
            ->map(fn ($c) => "- {$c->title}: {$c->dismiss_reason}")->implode("\n");

        return implode("\n\n", array_filter([
            'Today is ' . now()->format('j F Y') . ' in Dar es Salaam. Find funding calls that are open now.',
            "NIMR's research themes:\n- " . implode("\n- ", config('gmu.finder_themes', [])),
            $pages ? "Donor pages of open calls to read first:\n{$pages}" : null,
            $known ? "GMU already has these calls; do not record them:\n{$known}" : null,
            $dismissed ? "GMU recently turned these down, with its reasons. Do not record calls like them:\n{$dismissed}" : null,
        ]));
    }

    private function tools(): array
    {
        $text = fn (string $about) => ['type' => 'string', 'description' => $about];
        $quote = fn (string $what) => $text("The funder's own words that state {$what}, copied exactly. Empty if the funder does not state it.");

        return [
            ['type' => 'web_search_20260318', 'name' => 'web_search', 'max_uses' => 30],
            ['type' => 'web_fetch_20260318', 'name' => 'web_fetch', 'max_uses' => 40],
            [
                'name'         => 'record_call',
                'description'  => 'Record one open funding call for GMU to check. Call it once per call, after reading the call\'s own page. Leave a fact empty when the funder does not state it; never guess.',
                'strict'       => true,
                'input_schema' => [
                    'type'                 => 'object',
                    'additionalProperties' => false,
                    'required'             => ['title', 'funder', 'link', 'reference', 'opens', 'deadline', 'deadline_quote', 'amount', 'currency', 'amount_quote',
                        'per_institution', 'per_institution_count', 'per_institution_quote', 'stages', 'loi_deadline', 'stages_quote',
                        'can_nimr_apply', 'eligibility', 'eligibility_quote', 'what_it_funds', 'why_it_fits', 'theme', 'sources'],
                    'properties'           => [
                        'title'                 => $text('The call\'s title as the funder gives it.'),
                        'funder'                => $text('The funder\'s name.'),
                        'link'                  => $text('The call\'s own page.'),
                        'reference'             => $text('The funder\'s reference for the call, or empty.'),
                        'opens'                 => $text('The date applications open, YYYY-MM-DD, or empty.'),
                        'deadline'              => $text('The final application deadline, YYYY-MM-DD. For two stages, the full proposal\'s deadline.'),
                        'deadline_quote'        => $quote('the deadline'),
                        'amount'                => $text('The largest award per grant, as a plain number with no separators, or empty.'),
                        'currency'              => $text('The award\'s three-letter currency code, or empty.'),
                        'amount_quote'          => $quote('the award'),
                        'per_institution'       => ['type' => 'string', 'enum' => ['no_limit', 'limited', 'not_stated'], 'description' => 'Whether the funder limits applications per institution.'],
                        'per_institution_count' => ['type' => 'integer', 'description' => 'How many applications one institution may send when limited; 0 otherwise.'],
                        'per_institution_quote' => $quote('the limit, or that there is none'),
                        'stages'                => ['type' => 'string', 'enum' => ['one', 'letter_of_intent_first', 'not_stated'], 'description' => 'One stage, or a letter of intent (pre-proposal, concept note, expression of interest) before the full proposal.'],
                        'loi_deadline'          => $text('The letter of intent\'s deadline, YYYY-MM-DD, or empty.'),
                        'stages_quote'          => $quote('the stages'),
                        'can_nimr_apply'        => ['type' => 'string', 'enum' => ['yes', 'check'], 'description' => '"yes" when the funder\'s eligibility plainly includes an institution like NIMR; "check" when a condition needs GMU to confirm.'],
                        'eligibility'           => $text('Who may apply, in one or two plain sentences.'),
                        'eligibility_quote'     => $quote('who may apply'),
                        'what_it_funds'         => $text('What the call funds, in one plain sentence.'),
                        'why_it_fits'           => $text('Which of NIMR\'s themes it matches, in one plain sentence.'),
                        'theme'                 => $text('The one NIMR theme it fits best.'),
                        'sources'               => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'The pages you read for this call: the call page, then guidelines.'],
                    ],
                ],
            ],
        ];
    }

    /**
     * The portal's checks on one brief. It is kept for GMU, or filtered out with the reason, and
     * Claude is told which, so it can correct a brief or move on.
     */
    public function take(array $in, FinderRun $run): string
    {
        $run->increment('found');
        $title = trim((string) ($in['title'] ?? ''));
        $link = trim((string) ($in['link'] ?? ''));
        $deadline = $this->date($in['deadline'] ?? '');

        $reason = match (true) {
            $title === '' => 'it has no title',
            ! filter_var($link, FILTER_VALIDATE_URL) || ! preg_match('#^https?://#i', $link) => 'its link is not a web address',
            ! $deadline => 'its deadline is not stated',
            $deadline->copy()->endOfDay()->isPast() => 'its deadline has passed',
            default => $this->alreadyHave($link, $title),
        };
        if ($reason) {
            $run->update(['filtered' => [...($run->filtered ?? []), ['title' => $title ?: '(no title)', 'link' => $link, 'reason' => $reason]]]);

            return "Not recorded: {$reason}.";
        }

        $amount = preg_replace('/[^0-9.]/', '', (string) ($in['amount'] ?? ''));
        $currency = strtoupper(trim((string) ($in['currency'] ?? '')));
        $limit = in_array($in['per_institution'] ?? '', ['no_limit', 'limited'], true) ? $in['per_institution'] : 'not_stated';
        $count = $limit === 'limited' ? max(1, (int) ($in['per_institution_count'] ?? 1)) : null;
        $stages = in_array($in['stages'] ?? '', ['one', 'letter_of_intent_first'], true) ? $in['stages'] : 'not_stated';
        $loi = $stages === 'letter_of_intent_first' ? $this->date($in['loi_deadline'] ?? '') : null;
        $apply = ($in['can_nimr_apply'] ?? '') === 'yes' ? 'yes' : 'check';
        $funder = trim((string) ($in['funder'] ?? ''));

        $facts = [
            'deadline' => ['value' => $deadline->format('j M Y'), 'quote' => $q = trim((string) ($in['deadline_quote'] ?? '')), 'confirmed' => $this->showsDate($q, $deadline)],
            'amount' => $amount !== ''
                ? ['value' => trim($currency . ' ' . number_format((float) $amount)), 'quote' => $q = trim((string) ($in['amount_quote'] ?? '')), 'confirmed' => $this->showsAmount($q, (float) $amount)]
                : ['value' => 'Not stated', 'quote' => '', 'confirmed' => true],
            'per_institution' => ['value' => match ($limit) { 'limited' => $count . ' per institution', 'no_limit' => 'No limit', default => 'Not stated' },
                'quote' => $q = trim((string) ($in['per_institution_quote'] ?? '')), 'confirmed' => $limit !== 'not_stated' && $q !== ''],
            'stages' => ['value' => match ($stages) { 'letter_of_intent_first' => 'Letter of intent first' . ($loi ? ', by ' . $loi->format('j M Y') : ''), 'one' => 'One stage', default => 'Not stated' },
                'quote' => $q = trim((string) ($in['stages_quote'] ?? '')),
                'confirmed' => $stages === 'one' ? $q !== '' : ($stages === 'letter_of_intent_first' && (bool) preg_match('/letter of intent|\bLOI\b|pre-?proposal|concept note|expression of interest|outline/i', $q))],
            'eligibility' => ['value' => trim((string) ($in['eligibility'] ?? '')) ?: 'Not stated', 'quote' => $q = trim((string) ($in['eligibility_quote'] ?? '')), 'confirmed' => $apply === 'yes' && $q !== ''],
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
            'sources'               => array_values(array_filter((array) ($in['sources'] ?? []), fn ($s) => is_string($s) && filter_var($s, FILTER_VALIDATE_URL))),
        ]);
        $run->increment('kept');

        return 'Recorded for GMU.';
    }

    /** Why a call is not new to GMU, or null when it is. */
    private function alreadyHave(string $link, string $title): ?string
    {
        $key = SharedCall::normalise($link);
        $name = mb_strtolower($title);
        $same = fn ($c) => ($c->link && SharedCall::normalise($c->link) === $key) || mb_strtolower(trim($c->title)) === $name;

        return match (true) {
            FundingCall::get(['id', 'title', 'link'])->contains($same) => 'GMU has already posted it',
            SharedCall::where('status', 'new')->get(['id', 'title', 'link'])->contains($same) => 'a staff member has already shared it',
            ($found = FoundCall::get(['id', 'title', 'link', 'status'])->first($same)) !== null => $found->status === 'dismissed' ? 'GMU dismissed it before' : 'it is already waiting for GMU',
            default => null,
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

    /** GMU hears what the week's search found, or that it failed. */
    private function tellGmu(FinderRun $run): void
    {
        $gmu = $this->notifier->withRole(['coordinator', 'planning_officer']);

        if ($run->status === 'failed') {
            $this->notifier->tell($gmu, 'finder_failed', 'This week’s call search did not finish',
                'The call finder stopped before it finished: ' . $run->error . ' Calls it recorded before it stopped are on the calls page. IT can run it again with php artisan gmu:find-calls.',
                $run, 'gmu', 'Open funding calls');

            return;
        }
        if ($run->kept === 0) {
            return; // a week with nothing new is no news
        }

        $calls = $run->foundCalls()->orderBy('deadline')->get();
        $list = $calls->take(5)->map(fn ($c) => '"' . $c->title . '" (' . $c->funder . ', closes ' . $c->deadline->format('j M Y') . ')')->implode('; ');
        $this->notifier->tell($gmu, 'calls_found',
            $run->kept === 1 ? 'The call finder found 1 new call' : "The call finder found {$run->kept} new calls",
            sprintf('This week’s search found %s%s. Check the facts marked "Check" against the funder’s own words, then post each call for staff or dismiss it with a reason. Nothing reaches staff until GMU posts it.',
                $list, $calls->count() > 5 ? ', and ' . ($calls->count() - 5) . ' more' : ''),
            $run, 'gmu', 'See the found calls');
    }
}
