<?php

declare(strict_types=1);

use ColorChecker\InputException;
use ColorChecker\Inventory\Amount;
use ColorChecker\Inventory\BambuSpoolsSource;
use ColorChecker\Inventory\HttpClient;
use ColorChecker\Inventory\InventoryDetector;
use ColorChecker\Inventory\Spool;
use ColorChecker\Inventory\SpoolmanSource;

require_once __DIR__ . '/support/helpers.php';

test('Amount::toFloat reads JSON numbers and numeric strings only', function (): void {
    checkSame(640.0, Amount::toFloat(640));
    checkSame(12.5, Amount::toFloat(12.5));
    checkSame(250.0, Amount::toFloat('250'));
    checkSame(null, Amount::toFloat('250 g'));
    checkSame(null, Amount::toFloat(null));
    checkSame(null, Amount::toFloat([]));
});

const BAMBU_SPOOLS = '{"spools":['
    . '{"spool_id":"s1","brand":"Bambu Lab","series":"PLA Basic","material_type":"PLA","color_code":"#0A2989FF","colors":["#0A2989FF"],"color_name":"Blue","net_weight":640,"initial_weight":1000,"remain_percent":64,"status":"active"},'
    . '{"spool_id":"s2","brand":"Bambu Lab","series":"PETG HF","material_type":"PETG","color_code":"#FF0000FF","colors":[],"color_name":"Red","net_weight":0,"initial_weight":1000,"remain_percent":25,"status":"active"},'
    . '{"spool_id":"s3","brand":"X","series":"Y","material_type":"PLA","color_code":"#FFFFFFFF","net_weight":500,"status":"archived"},'
    . '{"brand":"Z","material_type":"PLA","color_code":"zzz","net_weight":500}'
    . ']}';

test('BambuSpoolsSource reads active spools and works out remaining grams', function (): void {
    $result = BambuSpoolsSource::fromJson(BAMBU_SPOOLS);
    checkSame(2, count($result->spools));
    $blue = $result->spools[0];
    checkSame('s1', $blue->id);
    checkSame('PLA Basic Blue', $blue->name);
    checkSame('Bambu Lab', $blue->vendor);
    checkSame('PLA', $blue->material);
    checkSame(['#0A2989'], $blue->hexes);
    checkSame(640.0, $blue->remainingGrams);
    checkSame(250.0, $result->spools[1]->remainingGrams);
    checkSame(['#FF0000'], $result->spools[1]->hexes);
    check(str_contains($result->warnings[0], '1 Bambu Studio spools were skipped'), implode('|', $result->warnings));
    thrownMessage(static fn () => BambuSpoolsSource::fromJson('{"other":1}'), InputException::class);
});

const SPOOLMAN_SPOOLS = '[
  {"id":1,"remaining_weight":812.5,"archived":false,"filament":{"name":"PLA Red","material":"PLA","color_hex":"FF0000","multi_color_hexes":null,"vendor":{"name":"Polymaker"}}},
  {"id":2,"remaining_weight":null,"archived":false,"filament":{"name":"Rainbow","material":"PLA","color_hex":"00FF00","multi_color_hexes":"FF0000,#00FF00,0000FFFF","vendor":null}},
  {"id":3,"remaining_weight":100,"archived":true,"filament":{"name":"Old","material":"PLA","color_hex":"000000"}},
  {"id":4,"remaining_weight":900,"archived":false,"filament":{"name":"No color","material":"PLA"}},
  {"id":5,"remaining_weight":50,"filament":{"name":"Eight digits","material":"PETG","color_hex":"1A2B3C4D"}}
]';

test('SpoolmanSource maps the JSON list to spools', function (): void {
    $result = SpoolmanSource::fromJson(SPOOLMAN_SPOOLS);
    checkSame(3, count($result->spools));
    $red = $result->spools[0];
    checkSame('1', $red->id);
    checkSame('PLA Red', $red->name);
    checkSame('Polymaker', $red->vendor);
    checkSame('PLA', $red->material);
    checkSame(['#FF0000'], $red->hexes);
    checkSame(812.5, $red->remainingGrams);
    $rainbow = $result->spools[1];
    checkSame(['#FF0000', '#00FF00', '#0000FF'], $rainbow->hexes);
    checkSame(null, $rainbow->remainingGrams);
    checkSame(null, $rainbow->vendor);
    checkSame(['#1A2B3C'], $result->spools[2]->hexes);
    check(str_contains($result->warnings[0], '1 Spoolman spools were skipped'));
    thrownMessage(static fn () => SpoolmanSource::fromJson('{"a":1}'), InputException::class);
    thrownMessage(static fn () => SpoolmanSource::fromJson('not json'), InputException::class);
});

test('SpoolmanSource fetches from the configured URL with the timeout', function (): void {
    $http = new class extends HttpClient {
        public string $url = '';
        public int $timeout = 0;

        public function get(string $url, int $timeoutSeconds): string
        {
            $this->url = $url;
            $this->timeout = $timeoutSeconds;

            return SPOOLMAN_SPOOLS;
        }
    };
    $result = (new SpoolmanSource($http))->load('http://spoolman.local:7912/', 7);
    checkSame('http://spoolman.local:7912/api/v1/spool', $http->url);
    checkSame(7, $http->timeout);
    checkSame(3, count($result->spools));
    thrownMessage(static fn () => (new SpoolmanSource($http))->load('ftp://x', 5), InputException::class);
});

test('InventoryDetector tells the file types apart by content', function (): void {
    checkSame('Bambu Studio', InventoryDetector::fromContents(BAMBU_SPOOLS)->spools[0]->source);
    checkSame('Spoolman', InventoryDetector::fromContents("\xEF\xBB\xBF " . SPOOLMAN_SPOOLS)->spools[0]->source);
    $notJson = thrownMessage(static fn () => InventoryDetector::fromContents("Name,Hex\nA,#FF0000\n"), InputException::class);
    check(str_contains($notJson, 'not JSON'), $notJson);
    thrownMessage(static fn () => InventoryDetector::fromContents(''), InputException::class);
    checkSame([], InventoryDetector::fromContents('[]')->spools);
    thrownMessage(static fn () => InventoryDetector::fromContents('{"hello":"world"}'), InputException::class);
});
