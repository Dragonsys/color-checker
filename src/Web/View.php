<?php

declare(strict_types=1);

namespace ColorChecker\Web;

/**
 * Renders a template file. The template gets $page (the PageModel) and $e (an HTML escaper).
 */
final class View
{
    public function __construct(private readonly string $templateFile)
    {
    }

    public function render(PageModel $page): string
    {
        $e = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $file = $this->templateFile;
        $output = static function () use ($file, $page, $e): string {
            ob_start();
            require $file;

            return (string) ob_get_clean();
        };

        return $output();
    }
}
