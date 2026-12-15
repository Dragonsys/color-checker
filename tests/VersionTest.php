<?php

declare(strict_types=1);

use ColorChecker\Version;

test('version follows SemVer', function (): void {
    check(preg_match('/^\d+\.\d+\.\d+(-[0-9A-Za-z.-]+)?$/', Version::VERSION) === 1, 'bad version ' . Version::VERSION);
});
