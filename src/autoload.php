<?php

declare(strict_types=1);

date_default_timezone_set('Europe/Madrid');
mb_internal_encoding('UTF-8');

// App\Domain\Tickets está en src/Domain/Tickets.php
spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'App\\')) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
