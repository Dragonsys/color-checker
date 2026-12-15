<?php

declare(strict_types=1);

require __DIR__ . '/../src/Version.php';

echo 'Color Checker ' . htmlspecialchars(\ColorChecker\Version::VERSION) . "\n";
