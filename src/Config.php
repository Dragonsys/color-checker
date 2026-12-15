<?php

declare(strict_types=1);

namespace ColorChecker;

use ColorChecker\Inventory\Amount;

/**
 * Settings: built-in defaults overridden by config/local.php (a PHP file that returns an array).
 */
final class Config
{
    private const array DEFAULTS = [
        'spoolman_url' => '',
        'spoolman_timeout' => 5,
        'have_max_delta_e' => 3.0,
        'close_max_delta_e' => 12.0,
        'max_upload_mb' => 300,
    ];

    /**
     * @param array<string, mixed> $values
     */
    private function __construct(private readonly array $values)
    {
    }

    public static function load(string $projectDirectory): self
    {
        return self::fromFile($projectDirectory . '/config/local.php');
    }

    public static function fromFile(string $file): self
    {
        $local = is_file($file) ? (static fn (): mixed => require $file)() : [];

        return new self(array_merge(self::DEFAULTS, is_array($local) ? $local : []));
    }

    /**
     * The Spoolman base URL, or an empty string when Spoolman is not set up.
     */
    public function spoolmanUrl(): string
    {
        $url = $this->values['spoolman_url'];

        return is_string($url) ? trim($url) : '';
    }

    public function spoolmanTimeout(): int
    {
        return max(1, min(60, (int) $this->number('spoolman_timeout')));
    }

    public function haveMaxDeltaE(): float
    {
        return max(0.0, $this->number('have_max_delta_e'));
    }

    public function closeMaxDeltaE(): float
    {
        return max($this->haveMaxDeltaE(), $this->number('close_max_delta_e'));
    }

    public function maxUploadMb(): int
    {
        return max(1, (int) $this->number('max_upload_mb'));
    }

    private function number(string $key): float
    {
        return Amount::toFloat($this->values[$key]) ?? (float) self::DEFAULTS[$key];
    }
}
