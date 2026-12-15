<?php

declare(strict_types=1);

/**
 * Builds small ZIP files for tests. Entries are deflated unless listed in $stored. With $zip64 the central directory
 * uses ZIP64 extra fields and a ZIP64 end record, like very large archives do.
 */
final class TestZip
{
    /**
     * @param array<string, string> $entries name => contents
     * @param list<string> $stored names of entries to store without compression
     */
    public static function build(array $entries, array $stored = [], bool $zip64 = false): string
    {
        $body = '';
        $directory = '';
        foreach ($entries as $name => $contents) {
            $name = (string) $name;
            $isStored = in_array($name, $stored, true);
            $data = $isStored ? $contents : (string) gzdeflate($contents);
            $method = $isStored ? 0 : 8;
            $crc = crc32($contents);
            $offset = strlen($body);
            $body .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, $method, 0, 0, $crc, strlen($data), strlen($contents), strlen($name), 0) . $name . $data;
            $directory .= self::directoryEntry($name, $method, $crc, strlen($data), strlen($contents), $offset, $zip64);
        }
        $count = count($entries);
        $directoryOffset = strlen($body);

        return $body . $directory . self::end($count, strlen($directory), $directoryOffset, $zip64);
    }

    private static function directoryEntry(string $name, int $method, int $crc, int $compressed, int $size, int $offset, bool $zip64): string
    {
        $extra = $zip64 ? pack('vvPPP', 1, 24, $size, $compressed, $offset) : '';
        $fieldCompressed = $zip64 ? 0xFFFFFFFF : $compressed;
        $fieldSize = $zip64 ? 0xFFFFFFFF : $size;
        $fieldOffset = $zip64 ? 0xFFFFFFFF : $offset;

        return pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 45, 0, $method, 0, 0, $crc, $fieldCompressed, $fieldSize, strlen($name), strlen($extra), 0, 0, 0, 0, $fieldOffset)
            . $name . $extra;
    }

    private static function end(int $count, int $directorySize, int $directoryOffset, bool $zip64): string
    {
        if (!$zip64) {
            return pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, $directorySize, $directoryOffset, 0);
        }
        $record = pack('VPvvVVPPPP', 0x06064b50, 44, 45, 45, 0, 0, $count, $count, $directorySize, $directoryOffset);
        $locator = pack('VVPV', 0x07064b50, 0, $directoryOffset + $directorySize, 1);

        return $record . $locator . pack('VvvvvVVv', 0x06054b50, 0xFFFF, 0xFFFF, 0xFFFF, 0xFFFF, 0xFFFFFFFF, 0xFFFFFFFF, 0);
    }

    /**
     * Writes a ZIP to a temporary file and returns its path. The file is removed when the script ends.
     *
     * @param array<string, string> $entries
     * @param list<string> $stored
     */
    public static function file(array $entries, array $stored = [], bool $zip64 = false): string
    {
        return self::tempFile(self::build($entries, $stored, $zip64));
    }

    public static function tempFile(string $contents): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'cc');
        file_put_contents($path, $contents);
        register_shutdown_function(static function () use ($path): void {
            if (is_file($path)) {
                unlink($path);
            }
        });

        return $path;
    }
}
