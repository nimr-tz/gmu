<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * A plain zip of stored files, without the zip extension (the portal's image doesn't
 * build it, and the server files aren't ours to change). Files are stored, not
 * compressed: proposals are PDFs and Word files, which barely shrink anyway.
 */
final class ZipPack
{
    /**
     * Write the files to a temporary zip and return its path.
     *
     * @param  array<string, string>  $files  name inside the zip => path on the private disk
     */
    public static function build(array $files): string
    {
        $path = tempnam(sys_get_temp_dir(), 'pack');
        $out = fopen($path, 'wb');
        if (! $out) {
            throw new RuntimeException('Could not prepare the download.');
        }

        [$time, $date] = self::dosTime(now());
        $central = '';
        $offset = 0;

        foreach ($files as $name => $stored) {
            $data = Storage::disk(GrantFiles::DISK)->get($stored);
            if ($data === null) {
                continue;
            }
            $crc = crc32($data);
            $size = strlen($data);
            $flags = 0x0800; // file names are UTF-8

            $local = pack('VvvvvvVVVvv', 0x04034b50, 20, $flags, 0, $time, $date, $crc, $size, $size, strlen($name), 0) . $name;
            fwrite($out, $local);
            fwrite($out, $data);

            $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, $flags, 0, $time, $date, $crc, $size, $size, strlen($name), 0, 0, 0, 0, 0, $offset) . $name;
            $offset += strlen($local) + $size;
        }

        $count = substr_count($central, pack('V', 0x02014b50));
        fwrite($out, $central);
        fwrite($out, pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($central), $offset, 0));
        fclose($out);

        return $path;
    }

    /** @return array{0:int,1:int} MS-DOS time and date */
    private static function dosTime(\DateTimeInterface $at): array
    {
        $y = max(1980, (int) $at->format('Y'));

        return [
            ((int) $at->format('G') << 11) | ((int) $at->format('i') << 5) | intdiv((int) $at->format('s'), 2),
            (($y - 1980) << 9) | ((int) $at->format('n') << 5) | (int) $at->format('j'),
        ];
    }
}
