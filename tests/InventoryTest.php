<?php

declare(strict_types=1);

use ColorChecker\InputException;
use ColorChecker\Inventory\Amount;
use ColorChecker\Inventory\BambuSpoolsSource;
use ColorChecker\Inventory\CsvSource;
use ColorChecker\Inventory\HttpClient;
use ColorChecker\Inventory\InventoryDetector;
use ColorChecker\Inventory\Spool;
use ColorChecker\Inventory\SpoolmanSource;

require_once __DIR__ . '/support/helpers.php';

test('Amount::grams understands units and separators', function (): void {
    checkSame(1000.0, Amount::grams('1000 g'));
    checkSame(1000.0, Amount::grams('1,000'));
    checkSame(1000.0, Amount::grams('1,000 g'));
    checkSame(750.0, Amount::grams('0.75 kg'));
    checkSame(750.0, Amount::grams('0,75kg'));
    checkSame(250.0, Amount::grams('250'));
    checkSame(500.0, Amount::grams('0.5', 'kg'));
    checkSame(1000.5, Amount::grams('1.000,5'));
    checkSame(1000.5, Amount::grams('1,000.5 g'));
    checkSame(1000000.0, Amount::grams('1.000.000'));
    checkSame(null, Amount::grams('abc'));
    checkSame(null, Amount::grams(''));
    checkSame(null, Amount::grams('75%'));
});

test('CsvSource reads a comma CSV and reports the columns it used', function (): void {
    $csv = "Brand,Name,Material,Color Hex,Remaining (g),Net Weight (g)\n"
        . "Bambu Lab,PLA Basic Red,PLA,#FF0000,420,1000\n"
        . "Prusament,Galaxy Black,PETG,2A2A2A,\"1,000 g\",1000\n";
    $result = (new CsvSource())->parse($csv);
    checkSame(2, count($result->spools));
    $first = $result->spools[0];
    checkSame('PLA Basic Red', $first->name);
    checkSame('Bambu Lab', $first->vendor);
    checkSame('PLA', $first->material);
    checkSame(['#FF0000'], $first->hexes);
    checkSame(420.0, $first->remainingGrams);
    checkSame(false, $first->colorFromName);
    checkSame(['#2A2A2A'], $result->spools[1]->hexes);
    checkSame(1000.0, $result->spools[1]->remainingGrams);
    check(str_contains($result->info[0], 'color hex = "Color Hex"'), $result->info[0]);
    check(str_contains($result->info[0], 'remaining weight = "Remaining (g)"'), $result->info[0]);
    checkSame([], $result->warnings);
});

test('CsvSource handles a BOM, semicolons, kilograms and other header names', function (): void {
    $csv = "\xEF\xBB\xBFVendor;Filament;Type;Hex_Code;Weight Remaining (kg)\n"
        . "eSun;Silk Blue;PLA;#0000FF;0.75 kg\n"
        . "eSun;Silk Pink;PLA;FFC0CB;0,5\n";
    $result = (new CsvSource())->parse($csv);
    checkSame(2, count($result->spools));
    checkSame('eSun', $result->spools[0]->vendor);
    checkSame('Silk Blue', $result->spools[0]->name);
    checkSame(750.0, $result->spools[0]->remainingGrams);
    checkSame(500.0, $result->spools[1]->remainingGrams);
});

test('CsvSource handles tab delimiters and quoted fields with the delimiter inside', function (): void {
    $csv = "manufacturer\tproduct\tcolour hex\tgrams left\n\"Poly, Inc\"\t\"Terra \"\"Green\"\"\"\t#00AA00\t300\n";
    $result = (new CsvSource())->parse($csv);
    checkSame(1, count($result->spools));
    checkSame('Poly, Inc', $result->spools[0]->vendor);
    checkSame('Terra "Green"', $result->spools[0]->name);
    checkSame(300.0, $result->spools[0]->remainingGrams);

    $csv = "Name,Brand,Hex\n\"Red, glossy\",X,#FF0000\n";
    checkSame('Red, glossy', (new CsvSource())->parse($csv)->spools[0]->name);
}); 

test('CsvSource creates one spool per unit of quantity at full weight', function (): void {
    $csv = "Name,Color,Qty,Net Weight\nBlack,#000000,3,1 kg\nWhite,#FFFFFF,1,1000\n";
    $result = (new CsvSource())->parse($csv);
    checkSame(4, count($result->spools));
    checkSame(['csv-2-1', 'csv-2-2', 'csv-2-3', 'csv-3'], array_map(static fn (Spool $s): string => $s->id, $result->spools));
    checkSame(1000.0, $result->spools[0]->remainingGrams);
    checkSame(1000.0, $result->spools[3]->remainingGrams);
    check(count($result->warnings) === 1 && str_contains($result->warnings[0], 'full spools'), implode('|', $result->warnings));
});

test('CsvSource works out remaining weight from used and net weight', function (): void {
    $csv = "Name,Hex,Used (g),Initial Weight (g)\nA,#112233,250,1000\nB,#445566,1200,1000\nC,#778899,,\n";
    $result = (new CsvSource())->parse($csv);
    checkSame(750.0, $result->spools[0]->remainingGrams);
    checkSame(0.0, $result->spools[1]->remainingGrams);
    checkSame(null, $result->spools[2]->remainingGrams);
});

test('CsvSource guesses colors from names and skips rows without a color', function (): void {
    $csv = "Color,Brand,Material\nRed,A,PLA\nLight Blue,B,PETG\nMystery,C,PLA\n,D,PLA\nClear,E,PETG\n";
    $result = (new CsvSource())->parse($csv);
    checkSame(3, count($result->spools));
    checkSame(['#FF0000', '#0000FF', '#F0F0F0'], array_map(static fn (Spool $s): string => $s->hexes[0], $result->spools));
    check($result->spools[0]->colorFromName);
    checkSame('Red', $result->spools[0]->name);
    $warnings = implode(' | ', $result->warnings);
    check(str_contains($warnings, '2 CSV rows were skipped'), $warnings);
    check(str_contains($warnings, '3 CSV rows have only a color name'), $warnings);
});

test('CsvSource reads hex codes from a color column but does not guess at RGB triples there', function (): void {
    $csv = "Color,Name\n#ABCDEF,One\n\"255, 128, 0\",Two\n";
    $result = (new CsvSource())->parse($csv);
    checkSame('#ABCDEF', $result->spools[0]->hexes[0]);
    checkSame(1, count($result->spools), 'a color column is only read as RGB when it is a hex column');
});

test('CsvSource reads RGB triples from an rgb column', function (): void {
    $result = (new CsvSource())->parse("Name,RGB\nOrange,\"255,128,0\"\n");
    checkSame('#FF8000', $result->spools[0]->hexes[0]);
});

test('CsvSource rejects files without a color column or rows', function (): void {
    $message = thrownMessage(static fn () => (new CsvSource())->parse("Name,Weight\nA,100\n"), InputException::class);
    check(str_contains($message, 'Name, Weight'), $message);
    thrownMessage(static fn () => (new CsvSource())->parse("Hex\n"), InputException::class);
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
    checkSame('CSV', InventoryDetector::fromContents("Name,Hex\nA,#FF0000\n")->spools[0]->source);
    checkSame([], InventoryDetector::fromContents('[]')->spools);
    thrownMessage(static fn () => InventoryDetector::fromContents('{"hello":"world"}'), InputException::class);
});
