<?php

declare(strict_types=1);

use ColorChecker\InputException;
use ColorChecker\Model\Need;
use ColorChecker\Model\ThreeMfReader;

require_once __DIR__ . '/support/TestZip.php';
require_once __DIR__ . '/support/helpers.php';

const PROJECT_SETTINGS = '{"filament_colour":["#FF0000","#00FF00","#0000FFFF"],"filament_type":["PLA","PETG","PLA"],'
    . '"filament_settings_id":["Red PLA","Green PETG","Blue PLA"],"filament_vendor":["A","B","C"]}';

function modelSettings(string $objects): string
{
    return '<?xml version="1.0" encoding="UTF-8"?><config>' . $objects . '</config>';
}

function meshModel(string $triangles): string
{
    return '<model><resources><object id="1"><mesh><triangles>' . $triangles . '</triangles></mesh></object></resources></model>';
}

/**
 * @param list<Need> $needs
 * @return list<int|null>
 */
function slotsOf(array $needs): array
{
    return array_map(static fn (Need $need): ?int => $need->slot, $needs);
}

test('ThreeMfReader uses slice_info of a sliced file and sums grams over plates', function (): void {
    $sliceInfo = '<?xml version="1.0"?><config>'
        . '<plate><metadata key="index" value="1"/>'
        . '<filament id="1" type="PLA" color="#FF0000" used_m="1.0" used_g="10.5"/>'
        . '<filament id="2" type="PETG" color="#00FF00FF" used_m="2.0" used_g="20"/></plate>'
        . '<plate><metadata key="index" value="2"/>'
        . '<filament id="1" type="PLA" color="#FF0000" used_m="0.5" used_g="4.5"/></plate></config>';
    $path = TestZip::file(['Metadata/slice_info.config' => $sliceInfo, 'Metadata/project_settings.config' => PROJECT_SETTINGS]);
    $result = (new ThreeMfReader())->read($path);
    checkSame(2, count($result->needs));
    checkSame([1, 2], slotsOf($result->needs));
    checkSame('#FF0000', $result->needs[0]->hex);
    checkSame('PLA', $result->needs[0]->material);
    checkNear(15.0, (float) $result->needs[0]->grams, 0.0001);
    checkSame('#00FF00', $result->needs[1]->hex);
    checkSame('PETG', $result->needs[1]->material);
    checkNear(20.0, (float) $result->needs[1]->grams, 0.0001);
    checkSame([], $result->warnings);
});

test('ThreeMfReader finds slots used by objects and painted triangles', function (): void {
    $objects = '<object id="1"><metadata key="extruder" value="1"/><part id="1" subtype="normal_part"/></object>'
        . '<object id="2"><metadata key="extruder" value="3"/><part id="1" subtype="normal_part"/><part id="2" subtype="normal_part"><metadata key="extruder" value="0"/></part></object>';
    $path = TestZip::file([
        'Metadata/project_settings.config' => PROJECT_SETTINGS,
        'Metadata/model_settings.config' => modelSettings($objects),
        '3D/3dmodel.model' => meshModel('<triangle v1="0" v2="1" v3="2"/><triangle v1="0" v2="1" v3="2" paint_color="8"/>'),
    ]);
    $result = (new ThreeMfReader())->read($path);
    checkSame([1, 2, 3], slotsOf($result->needs));
    checkSame('#0000FF', $result->needs[2]->hex);
    checkSame('PETG', $result->needs[1]->material);
    checkSame('Green PETG', $result->needs[1]->name);
    checkSame(null, $result->needs[0]->grams);
    check(str_contains(implode(' ', $result->warnings), 'not sliced'));
});

test('ThreeMfReader leaves out a slot nothing uses', function (): void {
    $objects = '<object id="1"><metadata key="extruder" value="1"/></object><object id="2"><metadata key="extruder" value="3"/></object>';
    $path = TestZip::file([
        'Metadata/project_settings.config' => PROJECT_SETTINGS,
        'Metadata/model_settings.config' => modelSettings($objects),
        '3D/3dmodel.model' => meshModel('<triangle v1="0" v2="1" v3="2"/>'),
    ]);
    checkSame([1, 3], slotsOf((new ThreeMfReader())->read($path)->needs));
});

test('ThreeMfReader uses part extruders, defaults to 1 and skips negative parts', function (): void {
    $objects = '<object id="1"><metadata key="extruder" value="1"/>'
        . '<part id="1" subtype="normal_part"><metadata key="extruder" value="2"/></part>'
        . '<part id="2" subtype="normal_part"/>'
        . '<part id="3" subtype="negative_part"><metadata key="extruder" value="3"/></part></object>'
        . '<object id="2"><part id="1" subtype="normal_part"/></object>';
    $path = TestZip::file([
        'Metadata/project_settings.config' => PROJECT_SETTINGS,
        'Metadata/model_settings.config' => modelSettings($objects),
    ]);
    checkSame([1, 2], slotsOf((new ThreeMfReader())->read($path)->needs));
});

test('ThreeMfReader reads paint from mesh files in 3D/Objects too', function (): void {
    $path = TestZip::file([
        'Metadata/project_settings.config' => PROJECT_SETTINGS,
        'Metadata/model_settings.config' => modelSettings('<object id="1"><metadata key="extruder" value="1"/></object>'),
        '3D/Objects/object_1.model' => meshModel('<triangle v1="0" v2="1" v3="2" paint_color="0C"/>'),
    ]);
    checkSame([1, 3], slotsOf((new ThreeMfReader())->read($path)->needs));
});

test('ThreeMfReader lists every slot with a warning when it cannot tell which are used', function (): void {
    $path = TestZip::file(['Metadata/project_settings.config' => PROJECT_SETTINGS]);
    $result = (new ThreeMfReader())->read($path);
    checkSame([1, 2, 3], slotsOf($result->needs));
    check(str_contains(implode(' ', $result->warnings), 'does not say which filaments'));
});

test('ThreeMfReader falls back to project settings when slice_info lists no filaments', function (): void {
    $path = TestZip::file([
        'Metadata/slice_info.config' => '<config><header><header_item key="X" value="1"/></header></config>',
        'Metadata/project_settings.config' => PROJECT_SETTINGS,
        'Metadata/model_settings.config' => modelSettings('<object id="1"><metadata key="extruder" value="2"/></object>'),
    ]);
    checkSame([2], slotsOf((new ThreeMfReader())->read($path)->needs));
});

test('ThreeMfReader explains files without Bambu data and files that are not ZIPs', function (): void {
    $message = thrownMessage(static fn () => (new ThreeMfReader())->read(TestZip::file(['3D/3dmodel.model' => '<model/>'])), InputException::class);
    checkSame('This 3MF has no Bambu Studio or OrcaSlicer filament data. Paste the colors instead.', $message);
    $message = thrownMessage(static fn () => (new ThreeMfReader())->read(TestZip::file(['Metadata/project_settings.config' => '{"x":1}'])), InputException::class);
    check(str_contains($message, 'no Bambu Studio or OrcaSlicer filament data'));
    $message = thrownMessage(static fn () => (new ThreeMfReader())->read(TestZip::tempFile('not a zip')), InputException::class);
    check(str_contains($message, 'not a valid 3MF'));
});

test('ThreeMfReader on a real project (skipped unless COLOR_CHECKER_SAMPLE_3MF names a file)', function (): void {
    $path = getenv('COLOR_CHECKER_SAMPLE_3MF');
    if (!is_string($path) || $path === '' || !is_file($path)) {
        echo "SKIP real-world 3MF: set COLOR_CHECKER_SAMPLE_3MF to a Bambu Studio or OrcaSlicer 3MF to run it\n";

        return;
    }
    $result = (new ThreeMfReader())->read($path);
    echo 'real-world 3MF found ' . count($result->needs) . " colors\n";
    foreach ($result->needs as $need) {
        echo '  slot ' . $need->slot . ' ' . $need->hex . ' ' . ($need->material ?? '-') . ' ' . ($need->name ?? '-') . "\n";
    }
    foreach ($result->warnings as $warning) {
        echo '  warning: ' . $warning . "\n";
    }
    check($result->needs !== []);
});
