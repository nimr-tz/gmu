<?php

namespace App\Services\Email;

use DomainException;

/**
 * Turns a list from anywhere (an Excel or CSV file, cells pasted from a spreadsheet, addresses copied
 * from an email) into rows and a guess at what each column holds. The person checks both, puts right
 * what is wrong, and people() reads the result.
 */
class ListReader
{
    public const MAX_ROWS = 20_000;

    public const MAX_COLUMNS = 30;

    /** What a column can hold. An empty key is a column to leave out. */
    public const COLUMNS = ['email' => 'Email', 'name' => 'Name', 'first' => 'First name', 'last' => 'Last name', 'organisation' => 'Organisation', '' => 'Leave out'];

    /** Headings people use, in English and Swahili. The order matters: "first name" also contains "name". */
    private const HEADINGS = [
        'email'        => '/e-?mail|barua\s*pepe/iu',
        'first'        => '/^(first|given|fore)[\s_-]*names?$|^jina la kwanza$/iu',
        'last'         => '/^(last|sur|family|second)[\s_-]*names?$|^jina la (mwisho|ukoo)$/iu',
        'organisation' => '/organi[sz]ation|company|institut|employer|cent(re|er)|department|taasisi|kampuni|kituo/iu',
        'name'         => '/^((full|contact|person|staff|your)[\s_-]*)?names?$|^majina?( kamili)?$|^jina( kamili)?$/iu',
    ];

    public function __construct(private AddressBook $book) {}

    /** @return array{rows: list<list<string>>, columns: list<string>} */
    public function file(string $name, string $bytes): array
    {
        $kind = mb_strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (str_starts_with($bytes, "PK\x03\x04")) {
            return $this->table((new ExcelFile($bytes))->rows(self::MAX_ROWS));
        }
        if (str_starts_with($bytes, "\xD0\xCF\x11\xE0")) {
            throw new DomainException('This is an old Excel file (.xls), or one locked with a password. Open it in Excel, save it as an Excel Workbook (.xlsx) without a password, and choose that.');
        }
        $text = $this->utf8($bytes);
        if (str_contains($text, "\0")) {
            throw new DomainException('This is not a list we can read. Choose an Excel, CSV or text file.');
        }

        return $kind === 'txt' ? $this->text($text) : $this->table($this->csv($text));
    }

    /** @return array{rows: list<list<string>>, columns: list<string>} */
    public function text(string $text): array
    {
        $text = $this->utf8($text);
        $lines = array_values(array_filter(preg_split('/\R/u', $text), fn ($l) => trim($l) !== ''));
        $top = $lines[0] ?? '';

        // Copied out of a spreadsheet, or with a heading row: it has columns.
        $headed = ! str_contains($top, '@') && preg_match(self::HEADINGS['email'], $top) && preg_match('/[,;\t]/', $top);
        if ($headed || (count($lines) && count(preg_grep('/\t/', $lines)) * 2 > count($lines))) {
            return $this->table($this->csv($text));
        }

        // Otherwise each line is read by itself, in whatever order it was written.
        $read = $this->book->parse($text);
        $rows = array_map(fn ($p) => [$p['name'] ?? '', $p['email'], $p['centre'] ?? ''], array_values($read['people']));

        return $this->checked([...$rows, ...array_map(fn ($line) => ['', $line, ''], $read['unread'])], ['name', 'email', 'organisation']);
    }

    /**
     * The people in the checked rows, each address once.
     *
     * @return array{people: array<string, array{email:string,name:?string,centre:?string}>, bad: int}
     */
    public function people(array $rows, array $columns): array
    {
        $at = array_flip(array_filter($columns, fn ($c) => is_string($c) && $c !== ''));
        $cell = fn (array $row, string $column) => isset($at[$column]) && is_scalar($v = $row[$at[$column]] ?? '') ? trim(preg_replace('/\s+/u', ' ', (string) $v)) : '';
        $people = [];
        $bad = 0;
        foreach ($rows as $row) {
            if (! is_array($row) || trim(implode('', array_filter($row, 'is_scalar'))) === '') {
                continue;
            }
            $found = array_values($this->book->parse($cell($row, 'email'))['people']);
            if (! $found) {
                $bad++;
                continue;
            }
            $name = $cell($row, 'name') ?: trim($cell($row, 'first') . ' ' . $cell($row, 'last'));
            foreach ($found as $i => $p) {
                $old = $people[$p['email']] ?? null;
                $people[$p['email']] = [
                    'email'  => $p['email'],
                    // Two addresses in one cell: both are this person's.
                    'name'   => ($name !== '' ? mb_substr($name, 0, 255) : $p['name']) ?? $old['name'] ?? null,
                    'centre' => ($o = $cell($row, 'organisation')) !== '' ? mb_substr($o, 0, 255) : ($old['centre'] ?? null),
                ];
            }
        }

        return ['people' => $people, 'bad' => $bad];
    }

    /** Rows with columns: find the heading row, and what each column holds. */
    private function table(array $rows): array
    {
        $rows = array_values(array_filter(array_map(fn ($r) => array_map(fn ($c) => trim((string) $c), array_slice($r, 0, self::MAX_COLUMNS)), $rows), fn ($r) => implode('', $r) !== ''));
        $width = $rows ? max(array_map('count', $rows)) : 0;
        $rows = array_map(fn ($r) => array_pad($r, $width, ''), $rows);

        // The email column is the one with the most addresses in it, whatever it is called.
        $hits = array_fill(0, $width, 0);
        foreach ($rows as $row) {
            foreach ($row as $i => $value) {
                $hits[$i] += (int) str_contains($value, '@');
            }
        }
        $columns = array_fill(0, $width, '');
        $email = $width && max($hits) ? array_search(max($hits), $hits, true) : null;

        // Headings are a row above the first address, with words we know. Titles above it go too.
        $heading = null;
        foreach (array_slice($rows, 0, 15) as $i => $row) {
            if (str_contains(implode('', $row), '@')) {
                break;
            }
            if (array_filter($row, fn ($c) => $c !== '' && $this->heading($c) !== null)) {
                $heading = $i;
            }
        }
        if ($heading !== null) {
            foreach ($rows[$heading] as $i => $words) {
                $holds = $this->heading($words);
                if ($holds !== null && $holds !== 'email' && ! in_array($holds, $columns, true)) {
                    $columns[$i] = $holds;
                } elseif ($holds === 'email') {
                    $email ??= $i;
                }
            }
            $rows = array_slice($rows, $heading + 1);
        } else {
            // No headings: the first column of words is the name, the next one where they work.
            $left = ['name', 'organisation'];
            for ($i = 0; $i < $width && $left; $i++) {
                $words = count(array_filter($rows, fn ($r) => preg_match('/\p{L}{2,}/u', $r[$i]) && ! str_contains($r[$i], '@')));
                if ($i !== $email && $words * 2 > count($rows)) {
                    $columns[$i] = array_shift($left);
                }
            }
        }
        if ($email !== null) {
            $columns[$email] = 'email';
        }

        return $this->checked($rows, $columns);
    }

    private function checked(array $rows, array $columns): array
    {
        if (! $rows) {
            throw new DomainException('There is nothing to read in that.');
        }
        if (count($rows) > self::MAX_ROWS) {
            throw new DomainException('This list is too long. Bring in at most ' . number_format(self::MAX_ROWS) . ' people at a time.');
        }

        return ['rows' => $rows, 'columns' => $columns];
    }

    private function heading(string $words): ?string
    {
        foreach (self::HEADINGS as $holds => $pattern) {
            if (preg_match($pattern, trim($words, " \t:*"))) {
                return $holds;
            }
        }

        return null;
    }

    /** @return list<list<string>> */
    private function csv(string $text): array
    {
        $sample = implode("\n", array_slice(preg_split('/\R/u', $text), 0, 20));
        $counts = array_combine(["\t", ';', ','], array_map(fn ($d) => substr_count($sample, $d), ["\t", ';', ',']));
        arsort($counts);

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $text);
        rewind($stream);
        $rows = [];
        while (($row = fgetcsv($stream, null, array_key_first($counts), '"', '')) !== false) {
            $rows[] = array_map('strval', $row);
            if (count($rows) > self::MAX_ROWS + 20) {
                break;
            }
        }
        fclose($stream);

        return $rows;
    }

    private function utf8(string $text): string
    {
        if (str_starts_with($text, "\xFF\xFE") || str_starts_with($text, "\xFE\xFF")) {
            $text = mb_convert_encoding($text, 'UTF-8', 'UTF-16'); // Excel's "Unicode text"
        } elseif (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }

        return preg_replace('/^\x{FEFF}/u', '', $text);
    }
}
