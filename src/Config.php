<?php

declare(strict_types=1);

namespace App;

/** Todo lo que cambia entre un ordenador y otro llega por variables de entorno. */
final readonly class Config
{
    public function __construct(
        public string $dsn,
        public string $dbUser,
        public string $dbPassword,
        public bool $demo = false,
        public string $erpUrl = '',
        public string $erpKey = '',
        public string $erpSecret = '',
    ) {
    }

    public static function fromEnvironment(): self
    {
        $env = static fn (string $name, string $default = ''): string => getenv($name) ?: $default;

        return new self(
            dsn: $env('DB_DSN', 'mysql:host=127.0.0.1;port=3307;dbname=gestor;charset=utf8mb4'),
            dbUser: $env('DB_USER', 'gestor'),
            dbPassword: $env('DB_PASSWORD', 'gestor'),
            demo: $env('APP_DEMO') === '1',
            erpUrl: rtrim($env('ERPNEXT_URL'), '/'),
            erpKey: $env('ERPNEXT_KEY'),
            erpSecret: $env('ERPNEXT_SECRET'),
        );
    }
}
