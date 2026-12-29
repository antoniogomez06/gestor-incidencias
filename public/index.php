<?php

declare(strict_types=1);

use App\Config;
use App\Database;
use App\Http\Request;
use App\Http\Response;
use App\Http\Session;
use App\Kernel;

// Con el servidor de pruebas de PHP, los archivos que existen los sirve él.
if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
    return false;
}

require dirname(__DIR__) . '/src/autoload.php';

try {
    $config = Config::fromEnvironment();
    $https = ($_SERVER['HTTPS'] ?? '') !== '' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    (new Kernel($config, new Database($config)))->handle(Request::fromGlobals(), Session::start($https))->send();
} catch (Throwable $error) {
    // El detalle va al registro del servidor. A quien está delante no le sirve, y puede contar de más.
    error_log((string) $error);
    Response::html('<!doctype html><meta charset="utf-8"><title>Error</title><p>Ha fallado algo por nuestra parte. Vuelve a intentarlo en un momento.', 500)->send();
}
