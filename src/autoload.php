<?php
declare(strict_types=1);

/** For anyone not using Composer: require this one file and the client works. */
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'FootballSoccerApi\\') && is_file($file = __DIR__ . '/' . substr($class, 18) . '.php')) {
        require_once $file;
    }
});
