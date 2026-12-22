<?php

namespace App\Services\Email;

use DomainException;
use XMLReader;

/**
 * The cells of an Excel workbook (.xlsx), as rows of text. An .xlsx file is a zip of XML; the live
 * server has no zip extension, so the few parts needed are taken out here with zlib. The file comes
 * from outside, so sizes are capped and anything odd is refused.
 */
class ExcelFile
{
    private const MAX_PART = 40_000_000;

    /** @var array<string, array{offset:int, packed:int, method:int}> */
    private array $parts = [];

    public function __construct(private string $bytes)
    {
        $end = strrpos($bytes, "PK\x05\x06");
        if ($end === false || strlen($bytes) < $end + 22) {
            throw new DomainException('This Excel file could not be read. Open it in Excel and save it again, or save it as CSV.');
        }
        ['count' => $count, 'at' => $at] = unpack('vcount/Vsize/Vat', $bytes, $end + 10);
        for ($i = 0; $i < $count && substr($bytes, $at, 4) === "PK\x01\x02"; $i++) {
            $h = unpack('vmethod/vtime/vdate/Vcrc/Vpacked/Vfull/vname/vextra/vcomment/vdisk/vint/Vext/Voffset', $bytes, $at + 10);
            $this->parts[substr($bytes, $at + 46, $h['name'])] = ['offset' => $h['offset'], 'packed' => $h['packed'], 'method' => $h['method']];
            $at += 46 + $h['name'] + $h['extra'] + $h['comment'];
        }
    }

    /**
     * The first sheet with an email address in it, or the first sheet there is.
     *
     * @return list<list<string>>
     */
    public function rows(int $max): array
    {
        $shared = $this->shared();
        $first = null;
        foreach ($this->sheets() as $path) {
            $rows = $this->sheet($path, $shared, $max);
            $first ??= $rows;
            foreach ($rows as $row) {
                if (str_contains(implode(' ', $row), '@')) {
                    return $rows;
                }
            }
        }

        return $first ?? throw new DomainException('This Excel file has no sheet that could be read. Save it as CSV and try again.');
    }

    /** @return list<string> the sheets' files, in the workbook's own order */
    private function sheets(): array
    {
        $targets = [];
        $this->each($this->part('xl/_rels/workbook.xml.rels'), function (XMLReader $x) use (&$targets) {
            if ($x->localName === 'Relationship') {
                $to = (string) $x->getAttribute('Target');
                $targets[$x->getAttribute('Id')] = str_starts_with($to, '/') ? ltrim($to, '/') : 'xl/' . $to;
            }
        });
        $sheets = [];
        $this->each($this->part('xl/workbook.xml'), function (XMLReader $x) use (&$sheets, $targets) {
            if ($x->localName === 'sheet') {
                $id = $x->getAttributeNs('id', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships')
                    ?? $x->getAttributeNs('id', 'http://purl.oclc.org/ooxml/officeDocument/relationships');
                $sheets[] = $targets[$id] ?? '';
            }
        });

        return array_values(array_filter($sheets, fn ($path) => isset($this->parts[$path])));
    }

    /** @return list<string> the texts cells point at by number */
    private function shared(): array
    {
        $texts = [];
        if (! isset($this->parts['xl/sharedStrings.xml'])) {
            return $texts;
        }
        $at = -1;
        $phonetic = false;
        $this->each($this->part('xl/sharedStrings.xml'), function (XMLReader $x) use (&$texts, &$at, &$phonetic) {
            match ($x->localName) {
                'si'       => $texts[++$at] = '',
                'r'        => $phonetic = false,
                'rPh'      => $phonetic = true, // how to pronounce it, not part of the text
                't'        => $phonetic || $at < 0 ?: $texts[$at] .= $x->readString(),
                default    => null,
            };
            if ($x->localName === 'si') {
                $phonetic = false;
            }
        });

        return $texts;
    }

    private function sheet(string $path, array $shared, int $max): array
    {
        $rows = [];
        $row = -1;
        $column = 0;
        $type = null;
        $this->each($this->part($path), function (XMLReader $x) use (&$rows, &$row, &$column, &$type, $shared, $max) {
            switch ($x->localName) {
                case 'row':
                    if (++$row > $max) {
                        throw new DomainException('This list is too long. Bring in at most ' . number_format($max) . ' people at a time.');
                    }
                    $rows[$row] = [];
                    $column = -1;
                    break;
                case 'c':
                    $column = preg_match('/^([A-Z]{1,3})\d/', (string) $x->getAttribute('r'), $m) ? $this->number($m[1]) : $column + 1;
                    $type = $x->getAttribute('t');
                    break;
                case 'v':
                case 't':
                    if ($row >= 0 && $column >= 0 && $column < ListReader::MAX_COLUMNS) {
                        $text = $x->readString();
                        $rows[$row][$column] = ($rows[$row][$column] ?? '') . ($type === 's' && $x->localName === 'v' ? ($shared[(int) $text] ?? '') : $text);
                    }
                    break;
            }
        });

        // Empty cells are left out of the file: put them back.
        return array_values(array_map(fn ($r) => $r ? array_replace(array_fill(0, max(array_keys($r)) + 1, ''), $r) : [], $rows));
    }

    /** "A" is 0, "AA" is 26. */
    private function number(string $letters): int
    {
        return array_reduce(str_split($letters), fn ($n, $l) => $n * 26 + ord($l) - 64, 0) - 1;
    }

    private function each(string $xml, callable $see): void
    {
        if (stripos($xml, '<!DOCTYPE') !== false) {
            throw new DomainException('This Excel file could not be read.');
        }
        $x = XMLReader::XML($xml, null, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT);
        while (@$x->read()) {
            if ($x->nodeType === XMLReader::ELEMENT) {
                $see($x);
            }
        }
        $x->close();
    }

    private function part(string $name): string
    {
        $p = $this->parts[$name] ?? throw new DomainException('This does not look like an Excel file. Save it again in Excel, or save it as CSV.');
        $h = unpack('vname/vextra', $this->bytes, $p['offset'] + 26);
        $packed = substr($this->bytes, $p['offset'] + 30 + $h['name'] + $h['extra'], $p['packed']);
        $xml = match ($p['method']) {
            0 => $packed,
            8 => @gzinflate($packed, self::MAX_PART),
            default => false,
        };

        return $xml !== false ? $xml : throw new DomainException('This Excel file is damaged or too large. Save it as CSV and try again.');
    }
}
