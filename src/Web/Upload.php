<?php

declare(strict_types=1);

namespace ColorChecker\Web;

use ColorChecker\InputException;

/**
 * Validates an uploaded file from $_FILES and explains upload errors.
 */
final class Upload
{
    /**
     * @param \Closure(string): bool $isUploaded Checks that a path is a file PHP received in this request
     */
    public function __construct(private readonly \Closure $isUploaded)
    {
    }

    public static function native(): self
    {
        return new self(is_uploaded_file(...));
    }

    /**
     * The temporary path of the uploaded file, or null when nothing was uploaded.
     *
     * @param array<mixed> $files
     */
    public function path(array $files, string $field, string $label): ?string
    {
        $file = $files[$field] ?? null;
        if (!is_array($file) || !isset($file['error']) || is_array($file['error'])) {
            return null;
        }
        $error = (int) $file['error'];
        if ($error === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new InputException($label . ': ' . self::describe($error));
        }
        $path = $file['tmp_name'] ?? null;
        if (!is_string($path) || !($this->isUploaded)($path)) {
            throw new InputException($label . ': the upload was not accepted.');
        }

        return $path;
    }

    public static function limitsText(): string
    {
        return 'This server accepts uploads up to ' . self::iniValue('upload_max_filesize') . ' per file (upload_max_filesize) and '
            . self::iniValue('post_max_size') . ' per request (post_max_size).';
    }

    private static function describe(int $error): string
    {
        return match ($error) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'the file is too large. ' . self::limitsText(),
            UPLOAD_ERR_PARTIAL => 'the upload was interrupted. Please try again.',
            UPLOAD_ERR_NO_TMP_DIR => 'the server has no temporary folder for uploads.',
            UPLOAD_ERR_CANT_WRITE => 'the server could not save the uploaded file.',
            UPLOAD_ERR_EXTENSION => 'a PHP extension stopped the upload.',
            default => 'the upload failed (error code ' . $error . ').',
        };
    }

    private static function iniValue(string $name): string
    {
        $value = ini_get($name);

        return $value === false || $value === '' ? 'unknown' : $value;
    }
}
