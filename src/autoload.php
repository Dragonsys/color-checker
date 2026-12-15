<?php

declare(strict_types=1);

/*
 * Class loader for the app: ColorChecker\Foo\Bar is src/Foo/Bar.php.
 */
spl_autoload_register(static function (string $class): void {
    $prefix = 'ColorChecker\\';
    if (str_starts_with($class, $prefix)) {
        $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
