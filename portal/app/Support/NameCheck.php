<?php

namespace App\Support;

use App\Models\Seed\SeedApplication;
use Illuminate\Support\Str;

/**
 * Compares a reviewer's name with the mentor and co-investigators typed in a
 * concept note. The names are free text, so this can only point GMU at a
 * possible match, never decide it. Two shared names (or one and a fitting
 * initial) are likely the same person; one shared name is only worth a look.
 */
class NameCheck
{
    public const LIKELY = 'danger';
    public const SHARES = 'warn';

    private const TITLES = ['dr', 'prof', 'professor', 'mr', 'mrs', 'ms', 'miss', 'eng', 'rev', 'sr', 'dkt', 'phd', 'msc', 'mph', 'bsc'];

    /** Words that start a job title or workplace, where a typed name ends. */
    private const NOT_NAMES = ['nimr', 'data', 'medical', 'lab', 'laboratory', 'research', 'researcher', 'scientist', 'officer', 'manager',
        'district', 'regional', 'referral', 'hospital', 'university', 'institute', 'centre', 'center', 'department', 'ministry', 'national',
        'senior', 'principal', 'chief', 'assistant', 'statistician', 'epidemiologist', 'nurse', 'clinician', 'clinical', 'public', 'health',
        'lecturer', 'school', 'college', 'section', 'unit'];

    /**
     * Everyone named in a note, one entry per name however the box was typed:
     * separated by commas, semicolons, "and", numbering or new lines.
     *
     * @return array<int, array{who: string, name: string, words: string[], names: string[]}>
     */
    public static function people(?string $mentor, ?string $coInvestigators): array
    {
        $people = [];
        foreach (['mentor' => $mentor, 'co-investigator' => $coInvestigators] as $who => $text) {
            $parts = collect(preg_split('~[;,\r\n/&()|•]+|\s+[-–—]\s+|\s+(?:and|na)\s+|\b\d+[.)]~iu', (string) $text))
                ->map(fn ($part) => trim($part, " \t.-*"))->filter()->values();

            foreach ($parts as $i => $part) {
                $people[] = self::person($who, $part);
                // "Kimaro, Sara": a surname and first name split by the comma.
                $next = $parts[$i + 1] ?? null;
                if ($next && count(self::names($part)) === 1 && count(self::names($next)) === 1) {
                    $people[] = self::person($who, $part . ' ' . $next);
                }
            }
        }

        return $people;
    }

    /** The words are split once here, as GMU's pickers check every reviewer against every note. */
    private static function person(string $who, string $name): array
    {
        return ['who' => $who, 'name' => $name, 'words' => self::words($name), 'names' => self::names($name)];
    }

    public static function peopleIn(SeedApplication $application): array
    {
        return self::people($application->mentor_name, $application->conceptField('co_investigators'));
    }

    /**
     * The closest match between a reviewer and the people named, or null.
     *
     * @return array{tone: string, who: string, name: string, shared: string}|null
     */
    public static function match(?string $reviewer, array $people): ?array
    {
        // One reviewer is checked against every note in the call, so keep their split name between calls.
        static $last = [null, [], []];
        if ($last[0] !== $reviewer) {
            $mine = self::words($reviewer);
            $last = [$reviewer, $mine, array_values(array_filter($mine, fn ($w) => mb_strlen($w) >= 3))];
        }
        [, $mine, $myNames] = $last;
        $weak = null;

        foreach ($people as $person) {
            $found = ['who' => $person['who'], 'name' => $person['name'], 'shared' => ''];

            if (count(array_intersect($myNames, $person['words'])) >= 2) {
                return ['tone' => self::LIKELY] + $found;
            }

            $names = $person['names'];
            $shared = array_values(array_intersect($myNames, $names));
            if (! $shared) {
                continue;
            }
            if (self::initialFits(array_diff($mine, $shared), array_diff($names, $shared))) {
                return ['tone' => self::LIKELY] + $found;
            }
            $weak ??= ['tone' => self::SHARES, 'shared' => Str::title($shared[0])] + $found;
        }

        return $weak;
    }

    /** "J. Mushi" and "John Mushi": the rest of one name is an initial of the other. */
    private static function initialFits(array $a, array $b): bool
    {
        foreach ($a as $x) {
            foreach ($b as $y) {
                if ((mb_strlen($x) === 1 || mb_strlen($y) === 1) && mb_substr($x, 0, 1) === mb_substr($y, 0, 1)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** The words of a name before any job title or workplace typed after it. */
    private static function names(string $text): array
    {
        $names = [];
        foreach (self::words($text) as $word) {
            if (in_array($word, self::NOT_NAMES, true)) {
                break;
            }
            $names[] = $word;
        }

        return $names;
    }

    /** @return string[] lower-case words, titles left out */
    private static function words(?string $text): array
    {
        $text = mb_strtolower(str_replace(['’', '‘'], "'", (string) $text));
        $words = preg_split('/[^\p{L}\']+/u', $text, -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique(array_diff($words, self::TITLES)));
    }
}
