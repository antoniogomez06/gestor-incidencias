<?php

/*
 * Crea las tablas si la base de datos está vacía. Con --demo la llena de datos inventados.
 *
 *   php bin/instalar.php --demo
 *   php bin/instalar.php --usuario=ana@empresa.es --nombre="Ana López"   (pide la contraseña)
 */

declare(strict_types=1);

use App\Auth;
use App\Config;
use App\Database;
use App\Demo;

require dirname(__DIR__) . '/src/autoload.php';

$options = getopt('', ['demo', 'usuario:', 'nombre:']);
$db = new Database(Config::fromEnvironment());

if ($db->value("SHOW TABLES LIKE 'tickets'") === false) {
    $db->pdo->exec((string) file_get_contents(dirname(__DIR__) . '/database/schema.sql'));
    echo "Tablas creadas\n";
}

if (isset($options['demo']) && (int) $db->value('SELECT COUNT(*) FROM users') === 0) {
    (new Demo($db, new DateTimeImmutable()))->fill();
    echo "Datos de demostración cargados\n";
}

if (isset($options['usuario'])) {
    echo 'Contraseña (mínimo 10 caracteres): ';
    $password = trim((string) fgets(STDIN));
    if (mb_strlen($password) < 10) {
        fwrite(STDERR, "Demasiado corta\n");
        exit(1);
    }
    $db->insert('users', [
        'name' => $options['nombre'] ?? $options['usuario'],
        'email' => mb_strtolower($options['usuario']),
        'password_hash' => Auth::hash($password),
        'role' => 'manager',
    ]);
    echo "Usuario creado\n";
}
