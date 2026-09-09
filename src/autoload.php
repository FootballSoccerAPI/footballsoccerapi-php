<?php
declare(strict_types=1);

/**
 * For anyone not using Composer.
 *
 * There is no requirement to install anything to use this — one require and
 * the client works. Composer is supported, not demanded.
 */
spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'FootballSoccerApi\\')) {
        return;
    }

    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, 18)) . '.php';

    // Exceptions all live in one file rather than one file each.
    if (!is_file($file)) {
        $file = __DIR__ . '/Exception.php';
    }

    if (is_file($file)) {
        require_once $file;
    }
});
