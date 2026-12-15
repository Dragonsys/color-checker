<?php

declare(strict_types=1);

namespace ColorChecker\Zip;

/**
 * One file in a ZIP archive, as listed in the central directory.
 */
final readonly class ZipEntry
{
    public function __construct(
        public string $name,
        public int $method,
        public int $flags,
        public int $compressedSize,
        public int $size,
        public int $headerOffset,
    ) {
    }
}
