<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

/**
 * Opens a funder's page for the call finder, so the portal itself checks that a link works and
 * that the words Claude quoted are really there. The addresses come from the open web, so only
 * public ones are opened: never one inside the office network, on any redirect.
 */
class CallPages
{
    private const MAX_BYTES = 8_000_000;

    private const MAX_REDIRECTS = 5;

    /** @var array<string, array{state: string, text: ?string}> pages already opened */
    private array $opened = [];

    /**
     * state: open; gone (the site says there is no such page); private (not a public address);
     * unreachable (the site refused or did not answer, which does not prove the page is wrong).
     * text is null when the page could not be read as text, such as a PDF.
     */
    public function open(string $url): array
    {
        return $this->opened[$url] ??= $this->fetch($url);
    }

    /** The words are on the page, whatever the spacing, punctuation, capitals and markup between them. */
    public static function shows(string $page, string $quote): bool
    {
        $quote = self::plain($quote);

        return mb_strlen($quote) >= 8 && str_contains(self::plain($page), $quote);
    }

    private function fetch(string $url): array
    {
        $none = fn (string $state) => ['state' => $state, 'text' => null];

        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $parts = parse_url($url) ?: [];
            $scheme = strtolower($parts['scheme'] ?? '');
            $host = $parts['host'] ?? '';
            $port = $parts['port'] ?? ($scheme === 'http' ? 80 : 443);
            if (! in_array($scheme, ['http', 'https'], true) || $host === '' || ! in_array($port, [80, 443], true) || isset($parts['user'])) {
                return $none('private');
            }
            $ips = $this->addresses($host);
            if (! $ips) {
                return $none('unreachable');
            }
            foreach ($ips as $ip) {
                if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
                    return $none('private');
                }
            }

            try {
                $response = Http::withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; LinkCheck/1.0)', 'Accept' => 'text/html,application/xhtml+xml,*/*;q=0.8'])
                    ->connectTimeout(10)->timeout(25)
                    ->withOptions([
                        'allow_redirects' => false, // each hop is checked above before it is opened
                        'curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$ips[0]}"]], // the address just checked, not a second lookup
                        'progress' => function ($total, $done) {
                            if ($done > self::MAX_BYTES) {
                                throw new \RuntimeException('The page is too large to read.');
                            }
                        },
                    ])->get($url);
            } catch (\Throwable) {
                return $none('unreachable');
            }

            if ($response->redirect() && $response->header('Location') !== '') {
                $url = (string) \GuzzleHttp\Psr7\UriResolver::resolve(new \GuzzleHttp\Psr7\Uri($url), new \GuzzleHttp\Psr7\Uri($response->header('Location')));
                continue;
            }
            if (in_array($response->status(), [404, 410], true)) {
                return $none('gone');
            }
            if (! $response->successful()) {
                return $none('unreachable');
            }

            $type = strtolower($response->header('Content-Type'));

            return ['state' => 'open', 'text' => $type === '' || str_contains($type, 'html') || str_starts_with($type, 'text/') ? $this->text($response->body(), $type) : null];
        }

        return $none('unreachable');
    }

    /** @return string[] the host's IPv4 addresses */
    protected function addresses(string $host): array
    {
        return gethostbynamel($host) ?: [];
    }

    private function text(string $body, string $type): string
    {
        if (preg_match('/charset=["\']?([\w-]+)/i', $type . ' ' . substr($body, 0, 2000), $m) && strtolower($m[1]) !== 'utf-8') {
            $body = @iconv($m[1], 'UTF-8//IGNORE', $body) ?: $body;
        }
        $body = mb_scrub($body, 'UTF-8');
        $body = preg_replace('#<(script|style|noscript)\b.*?</\1>#is', ' ', $body) ?? $body;

        return html_entity_decode(preg_replace('/<[^>]*>/', ' ', $body) ?? $body, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** Letters and digits only, with the point or comma inside a number kept: 1.5 is not 15. */
    private static function plain(string $text): string
    {
        return mb_strtolower(preg_replace('/(?<!\d)[.,]|[.,](?!\d)|[^\p{L}\p{N}.,]/u', '', mb_scrub($text, 'UTF-8')) ?? '');
    }
}
