<?php

declare(strict_types=1);

namespace ColorChecker\Zip;

/**
 * Minimal ZIP reader that works with fseek and never loads the whole archive. It reads the end-of-central-directory
 * record (ZIP64 included), lists the entries, and extracts or streams single entries (stored or deflate).
 */
final class ZipReader
{
    private const int MAX32 = 0xFFFFFFFF;
    private const int MAX16 = 0xFFFF;
    private const int EOCD_SIZE = 22;
    private const int ZIP64_LOCATOR_SIZE = 20;
    private const int MAX_DIRECTORY_BYTES = 67108864;
    private const int DEFAULT_EXTRACT_LIMIT = 33554432;
    private const int DEFAULT_CHUNK = 262144;
    private const int METHOD_STORED = 0;
    private const int METHOD_DEFLATE = 8;

    /** @var array<string, ZipEntry> */
    private array $entries = [];

    /**
     * @param resource $handle
     */
    private function __construct(private $handle)
    {
    }

    public function __destruct()
    {
        fclose($this->handle);
    }

    public static function open(string $path): self
    {
        $handle = is_file($path) ? @fopen($path, 'rb') : false;
        if ($handle === false) {
            throw new ZipException('Cannot open the file.');
        }
        $zip = new self($handle);
        $zip->readDirectory();

        return $zip;
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_map('strval', array_keys($this->entries));
    }

    public function has(string $name): bool
    {
        return isset($this->entries[$name]);
    }

    public function entry(string $name): ZipEntry
    {
        return $this->entries[$name] ?? throw new ZipException('Entry not found: ' . $name);
    }

    /**
     * Returns the whole uncompressed entry. Use stream() for entries that can be large.
     */
    public function extract(string $name, int $maxBytes = self::DEFAULT_EXTRACT_LIMIT): string
    {
        if ($this->entry($name)->size > $maxBytes) {
            throw new ZipException('Entry is too large to read into memory: ' . $name);
        }
        $data = '';
        $this->stream($name, static function (string $chunk) use (&$data, $maxBytes): void {
            $data .= $chunk;
            if (strlen($data) > $maxBytes) {
                throw new ZipException('Entry is larger than its header says.');
            }
        });

        return $data;
    }

    /**
     * Passes the uncompressed entry to $sink piece by piece.
     *
     * @param callable(string): void $sink
     */
    public function stream(string $name, callable $sink, int $chunkSize = self::DEFAULT_CHUNK): void
    {
        $entry = $this->entry($name);
        if (($entry->flags & 1) !== 0) {
            throw new ZipException('Encrypted entries are not supported: ' . $name);
        }
        if ($entry->method !== self::METHOD_STORED && $entry->method !== self::METHOD_DEFLATE) {
            throw new ZipException('Unsupported compression method ' . $entry->method . ' for ' . $name);
        }
        $inflater = $entry->method === self::METHOD_DEFLATE ? inflate_init(ZLIB_ENCODING_RAW) : null;
        if ($inflater === false) {
            throw new ZipException('Cannot start decompression.');
        }
        fseek($this->handle, $this->dataOffset($entry));
        $remaining = $entry->compressedSize;
        while ($remaining > 0) {
            $chunk = fread($this->handle, min($chunkSize, $remaining));
            if ($chunk === false || $chunk === '') {
                throw new ZipException('The archive is truncated.');
            }
            $remaining -= strlen($chunk);
            $out = $inflater === null ? $chunk : @inflate_add($inflater, $chunk, $remaining > 0 ? ZLIB_NO_FLUSH : ZLIB_FINISH);
            if ($out === false) {
                throw new ZipException('Corrupt compressed data in ' . $name);
            }
            if ($out !== '') {
                $sink($out);
            }
        }
    }

    private function readDirectory(): void
    {
        $fileSize = $this->fileSize();
        if ($fileSize < self::EOCD_SIZE) {
            throw new ZipException('Not a ZIP file.');
        }
        $tailStart = max(0, $fileSize - (self::MAX16 + self::EOCD_SIZE + self::ZIP64_LOCATOR_SIZE));
        $tail = $this->readAt($tailStart, $fileSize - $tailStart);
        $position = strrpos($tail, "PK\x05\x06");
        if ($position === false) {
            throw new ZipException('Not a ZIP file (no end-of-central-directory record).');
        }
        $eocd = self::fields('vdisk/vcdDisk/vdiskEntries/ventries/VcdSize/VcdOffset', $tail, $position + 4);
        $directorySize = $eocd['cdSize'];
        $directoryOffset = $eocd['cdOffset'];
        if ($directorySize === self::MAX32 || $directoryOffset === self::MAX32 || $eocd['entries'] === self::MAX16) {
            [$directorySize, $directoryOffset] = $this->readZip64Directory($tail, $position);
        }
        if ($directorySize > self::MAX_DIRECTORY_BYTES || $directoryOffset + $directorySize > $fileSize) {
            throw new ZipException('The ZIP central directory is invalid.');
        }
        $this->parseDirectory($this->readAt($directoryOffset, $directorySize));
    }

    /**
     * @return array{int, int} directory size and offset
     */
    private function readZip64Directory(string $tail, int $eocdPosition): array
    {
        $locator = $eocdPosition - self::ZIP64_LOCATOR_SIZE;
        if ($locator < 0 || substr($tail, $locator, 4) !== "PK\x06\x07") {
            throw new ZipException('The ZIP64 end-of-central-directory locator is missing.');
        }
        $recordOffset = self::fields('Vdisk/Poffset', $tail, $locator + 4)['offset'];
        $record = $this->readAt($recordOffset, 56);
        if (substr($record, 0, 4) !== "PK\x06\x06") {
            throw new ZipException('The ZIP64 end-of-central-directory record is missing.');
        }
        $fields = self::fields('Psize/vmade/vneeded/Vdisk/VcdDisk/PdiskEntries/Pentries/PcdSize/PcdOffset', $record, 4);

        return [$fields['cdSize'], $fields['cdOffset']];
    }

    private function parseDirectory(string $directory): void
    {
        $length = strlen($directory);
        $position = 0;
        while ($position + 46 <= $length && substr($directory, $position, 4) === "PK\x01\x02") {
            $f = self::fields(
                'vmade/vneeded/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnameLen/vextraLen/vcommentLen/vdisk/vintAttr/VextAttr/VlocalOffset',
                $directory,
                $position + 4,
            );
            $name = substr($directory, $position + 46, $f['nameLen']);
            $extra = substr($directory, $position + 46 + $f['nameLen'], $f['extraLen']);
            [$size, $compressed, $offset] = self::zip64Values($extra, $f['usize'], $f['csize'], $f['localOffset']);
            $this->entries[$name] ??= new ZipEntry($name, $f['method'], $f['flags'], $compressed, $size, $offset);
            $position += 46 + $f['nameLen'] + $f['extraLen'] + $f['commentLen'];
        }
    }

    /**
     * Replaces sizes and offsets that are 0xFFFFFFFF with the 64-bit values from the ZIP64 extra field (id 1).
     *
     * @return array{int, int, int} uncompressed size, compressed size, header offset
     */
    private static function zip64Values(string $extra, int $size, int $compressed, int $offset): array
    {
        $values = [$size, $compressed, $offset];
        $position = 0;
        while ($position + 4 <= strlen($extra)) {
            $header = self::fields('vid/vlength', $extra, $position);
            $cursor = $position + 4;
            $end = $cursor + $header['length'];
            if ($header['id'] === 1) {
                foreach ($values as $index => $value) {
                    if ($value === self::MAX32 && $cursor + 8 <= $end) {
                        $values[$index] = self::fields('Pvalue', $extra, $cursor)['value'];
                        $cursor += 8;
                    }
                }
            }
            $position = $end;
        }

        return [$values[0], $values[1], $values[2]];
    }

    private function dataOffset(ZipEntry $entry): int
    {
        $header = $this->readAt($entry->headerOffset, 30);
        if (substr($header, 0, 4) !== "PK\x03\x04") {
            throw new ZipException('Bad local header for ' . $entry->name);
        }
        $f = self::fields('vnameLen/vextraLen', $header, 26);

        return $entry->headerOffset + 30 + $f['nameLen'] + $f['extraLen'];
    }

    private function fileSize(): int
    {
        $stat = fstat($this->handle);

        return $stat === false ? 0 : $stat['size'];
    }

    private function readAt(int $offset, int $length): string
    {
        if ($length === 0) {
            return '';
        }
        $data = stream_get_contents($this->handle, $length, $offset);
        if ($data === false || strlen($data) !== $length) {
            throw new ZipException('The archive is truncated.');
        }

        return $data;
    }

    /**
     * @return array<string, int>
     */
    private static function fields(string $format, string $data, int $offset): array
    {
        $values = @unpack($format, $data, $offset);
        if ($values === false) {
            throw new ZipException('The archive is truncated.');
        }

        return array_map('intval', $values);
    }
}
