<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/TestCase.php';

// Se crea la base de datos de pruebas desde cero, con el mismo esquema que la de verdad.
putenv('DB_DSN=' . (getenv('TEST_DB_DSN') ?: 'mysql:host=127.0.0.1;port=3307;dbname=gestor_test;charset=utf8mb4'));
$pdo = (new App\Database(App\Config::fromEnvironment()))->pdo;
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
    $pdo->exec("DROP TABLE `$table`");
}
$pdo->exec((string) file_get_contents(dirname(__DIR__) . '/database/schema.sql'));
