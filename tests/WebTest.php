<?php

declare(strict_types=1);

use ColorChecker\Config;
use ColorChecker\InputException;
use ColorChecker\Inventory\HttpClient;
use ColorChecker\Inventory\SpoolmanSource;
use ColorChecker\Matching\MatchResult;
use ColorChecker\Matching\Status;
use ColorChecker\Web\CheckService;
use ColorChecker\Web\Csrf;
use ColorChecker\Web\Format;
use ColorChecker\Web\Upload;

require_once __DIR__ . '/support/TestZip.php';
require_once __DIR__ . '/support/helpers.php';

/**
 * A service that treats every path as an upload and fetches this Spoolman JSON.
 */
function serviceFor(Config $config, string $spoolmanJson = '[]'): CheckService
{
    $http = new class ($spoolmanJson) extends HttpClient {
        public function __construct(private readonly string $json)
        {
        }

        public function get(string $url, int $timeoutSeconds): string
        {
            return $this->json;
        }
    };

    return new CheckService($config, new SpoolmanSource($http), new Upload(static fn (string $path): bool => is_file($path)));
}

function configWith(string $php): Config
{
    return Config::fromFile(TestZip::tempFile("<?php\nreturn " . $php . ";\n"));
}

/**
 * @return array<string, array<string, mixed>>
 */
function uploaded(string $field, string $path): array
{
    return [$field => ['name' => 'x', 'type' => '', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => 1]];
}

test('Config has defaults and local.php overrides them', function (): void {
    $defaults = Config::fromFile('/nonexistent/local.php');
    checkSame('', $defaults->spoolmanUrl());
    checkSame(5, $defaults->spoolmanTimeout());
    checkSame(3.0, $defaults->haveMaxDeltaE());
    checkSame(12.0, $defaults->closeMaxDeltaE());

    $config = configWith("['spoolman_url' => ' http://x:7912 ', 'have_max_delta_e' => 2.5, 'close_max_delta_e' => 1, 'spoolman_timeout' => 999]");
    checkSame('http://x:7912', $config->spoolmanUrl());
    checkSame(2.5, $config->haveMaxDeltaE());
    checkSame(2.5, $config->closeMaxDeltaE(), 'close can never be below have');
    checkSame(60, $config->spoolmanTimeout());
    checkSame(5, Config::fromFile(TestZip::tempFile('<?php return "not an array";'))->spoolmanTimeout());
});

test('CheckService runs a pasted list against an uploaded spools.json', function (): void {
    $spools = TestZip::tempFile('{"spools":[{"spool_id":"r","series":"Red","material_type":"PLA","colors":["#FE0000FF"],"net_weight":500,"status":"active"},{"spool_id":"b","series":"Blue","material_type":"PLA","colors":["#0000FFFF"],"net_weight":30,"status":"active"}]}');
    $post = ['model_source' => 'paste', 'model_paste' => "#FF0000 PLA 100g\n#0000FF PLA 100g\n#00FF00 PLA 10g", 'inventory_source' => 'file'];
    $report = serviceFor(configWith('[]'))->run($post, uploaded('inventory_file', $spools));
    checkSame([], $report->errors);
    checkSame(3, count($report->results));
    checkSame([Status::Have, Status::Have, Status::Missing], array_map(static fn (MatchResult $r): Status => $r->status, $report->results));
    checkSame('2 have, 0 close, 1 missing — 1 short on grams', $report->summary());
});

test('CheckService reads a 3MF and uses Spoolman when it is chosen', function (): void {
    $threeMf = TestZip::file(['Metadata/slice_info.config' => '<config><plate><filament id="1" type="PLA" color="#FF0000" used_g="25"/></plate></config>']);
    $spoolman = '[{"id":9,"remaining_weight":900,"archived":false,"filament":{"name":"Red","material":"PLA","color_hex":"FF0000"}}]';
    $config = configWith("['spoolman_url' => 'http://spoolman.local']");
    $report = serviceFor($config, $spoolman)->run(['model_source' => '3mf', 'inventory_source' => 'spoolman'], uploaded('model_file', $threeMf));
    checkSame([], $report->errors);
    checkSame('1 have, 0 close, 0 missing — grams are enough', $report->summary());
});

test('CheckService shows every problem it finds', function (): void {
    $report = serviceFor(configWith('[]'))->run(['model_source' => '3mf', 'inventory_source' => 'spoolman'], []);
    checkSame(2, count($report->errors));
    check(str_contains($report->errors[0], 'Choose a 3MF file'));
    check(str_contains($report->errors[1], 'Spoolman is not set up'));

    $report = serviceFor(configWith('[]'))->run(['model_source' => 'paste', 'model_paste' => 'nonsense', 'inventory_source' => 'file'], []);
    check(str_contains($report->errors[0], 'No colors found'));
    check(str_contains($report->errors[0], 'Line 1'));
    check(str_contains($report->errors[1], 'Choose an inventory file'));

    $empty = TestZip::tempFile('[]');
    $report = serviceFor(configWith('[]'))->run(['model_source' => 'paste', 'model_paste' => '#FF0000', 'inventory_source' => 'file'], uploaded('inventory_file', $empty));
    check(str_contains($report->errors[0], 'No spools'));
});

test('CheckService explains a Spoolman failure and offers the upload instead', function (): void {
    $config = configWith("['spoolman_url' => 'http://spoolman.local']");
    $report = serviceFor($config, 'garbage')->run(['model_source' => 'paste', 'model_paste' => '#FF0000', 'inventory_source' => 'spoolman'], []);
    check(str_contains($report->errors[0], 'upload an inventory file instead'), implode('|', $report->errors));
});

test('Upload explains upload errors including the server limits', function (): void {
    $upload = new Upload(static fn (string $path): bool => true);
    $tooBig = ['f' => ['name' => 'a', 'type' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_INI_SIZE, 'size' => 0]];
    $message = thrownMessage(static fn () => $upload->path($tooBig, 'f', '3MF file'), InputException::class);
    check(str_contains($message, 'too large') && str_contains($message, 'upload_max_filesize') && str_contains($message, 'post_max_size'), $message);
    $partial = ['f' => ['name' => 'a', 'type' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_PARTIAL, 'size' => 0]];
    check(str_contains(thrownMessage(static fn () => $upload->path($partial, 'f', 'X'), InputException::class), 'interrupted'));
    $none = ['f' => ['name' => '', 'type' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0]];
    checkSame(null, $upload->path($none, 'f', 'X'));
    checkSame(null, $upload->path([], 'f', 'X'));
    $strict = new Upload(static fn (string $path): bool => false);
    thrownMessage(static fn () => $strict->path(uploaded('f', __FILE__), 'f', 'X'), InputException::class);
});

test('Csrf accepts only the session token', function (): void {
    $_SESSION = [];
    $token = Csrf::token();
    checkSame($token, Csrf::token());
    check(Csrf::isValid($token));
    check(!Csrf::isValid('other'));
    check(!Csrf::isValid(null));
    $_SESSION = [];
    check(!Csrf::isValid(''));
});

test('Format shows grams and the grams outcome in words', function (): void {
    checkSame('120 g', Format::grams(120.0));
    checkSame('120.5 g', Format::grams(120.5));
    checkSame('unknown', Format::grams(null));
    checkSame('3.0', Format::deltaE(3.04));
});
