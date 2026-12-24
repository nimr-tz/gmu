<?php

namespace App\Support;

/** A plain zip of a few documents, without the zip extension, which the live server lacks. Files are stored, not compressed. */
final class ZipFile
{
    /** @param array<string, string> $files name in the zip => contents */
    public static function make(array $files): string
    {
        $body = $index = '';
        foreach ($files as $name => $data) {
            $size = strlen($data);
            // Version, UTF-8 names, stored, no time (1 Jan 1980), checksum, sizes, name length, no extra field.
            $head = pack('vvvvvVVVvv', 20, 0x0800, 0, 0, 33, crc32($data), $size, $size, strlen($name), 0);
            $index .= "PK\x01\x02" . pack('v', 20) . $head . pack('vvvVV', 0, 0, 0, 0, strlen($body)) . $name;
            $body .= "PK\x03\x04" . $head . $name . $data;
        }

        return $body . $index . "PK\x05\x06" . pack('vvvvVVv', 0, 0, count($files), count($files), strlen($index), strlen($body), 0);
    }
}
