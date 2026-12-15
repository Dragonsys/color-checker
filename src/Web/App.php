<?php

declare(strict_types=1);

namespace ColorChecker\Web;

use ColorChecker\Config;
use ColorChecker\Inventory\HttpClient;
use ColorChecker\Inventory\SpoolmanSource;
use ColorChecker\Version;

/**
 * The web entry point: handles the request and prints the page.
 */
final class App
{
    public static function run(string $projectDirectory): void
    {
        $config = Config::load($projectDirectory);
        session_start([
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'use_strict_mode' => true,
            'cookie_secure' => ($_SERVER['HTTPS'] ?? 'off') !== 'off',
        ]);
        header('Content-Type: text/html; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; style-src-attr 'unsafe-inline'; img-src 'self' data:; form-action 'self'; base-uri 'none'");

        $report = null;
        $pageErrors = [];
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (self::requestWasDropped()) {
                $pageErrors[] = 'The upload was too large and the server dropped it. ' . Upload::limitsText();
            } elseif (!Csrf::isValid($_POST['csrf'] ?? null)) {
                $pageErrors[] = 'The form has expired. Please try again.';
            } else {
                $service = new CheckService($config, new SpoolmanSource(new HttpClient()), Upload::native());
                $report = $service->run($_POST, $_FILES);
            }
        }

        $spoolman = $config->spoolmanUrl() !== '';
        $source = $_POST['inventory_source'] ?? null;
        $model = $_POST['model_source'] ?? null;
        $paste = $_POST['model_paste'] ?? '';
        $page = new PageModel(
            version: Version::VERSION,
            csrfToken: Csrf::token(),
            spoolmanConfigured: $spoolman,
            haveMaxDeltaE: $config->haveMaxDeltaE(),
            closeMaxDeltaE: $config->closeMaxDeltaE(),
            maxUploadMb: $config->maxUploadMb(),
            uploadLimits: Upload::limitsText(),
            modelSource: $model === 'paste' ? 'paste' : '3mf',
            inventorySource: $spoolman && $source !== 'file' ? 'spoolman' : 'file',
            pastedColors: is_string($paste) ? $paste : '',
            report: $report,
            pageErrors: $pageErrors,
        );
        echo (new View($projectDirectory . '/templates/page.php'))->render($page);
    }

    /**
     * When a request is bigger than post_max_size, PHP drops the whole body: no fields and no files arrive.
     */
    private static function requestWasDropped(): bool
    {
        return $_POST === [] && $_FILES === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
    }
}
