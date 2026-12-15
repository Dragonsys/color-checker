<?php

declare(strict_types=1);

use ColorChecker\Material;

test('Material::normalize drops noise words and keeps fibers', function (): void {
    checkSame('PLA', Material::normalize('PLA'));
    checkSame('PLA', Material::normalize('pla+'));
    checkSame('PLA', Material::normalize('PLA Basic'));
    checkSame('PLA', Material::normalize('PLA Silk'));
    checkSame('PLA', Material::normalize('Matte PLA'));
    checkSame('PETG', Material::normalize('PETG HF'));
    checkSame('PLA-CF', Material::normalize('PLA-CF'));
    checkSame('PLA-CF', Material::normalize('PLA CF'));
    checkSame('PETG-GF', Material::normalize('petg-gf'));
    checkSame('', Material::normalize(null));
    checkSame('', Material::normalize('  '));
});

test('Material::compatible treats unknown as compatible and fibers as different', function (): void {
    check(Material::compatible('PLA', 'PLA Matte'));
    check(Material::compatible(null, 'PETG'));
    check(Material::compatible('PETG', null));
    check(!Material::compatible('PLA', 'PETG'));
    check(!Material::compatible('PLA', 'PLA-CF'));
});
