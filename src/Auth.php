<?php

declare(strict_types=1);

namespace App;

use App\Domain\DomainError;
use App\Domain\User;
use DateTimeImmutable;

final readonly class Auth
{
    private const MAX_ATTEMPTS = 5;
    private const WINDOW = '-15 minutes';

    // Se compara con esto cuando el correo no existe. Así tarda lo mismo y no se puede averiguar
    // quién tiene cuenta midiendo la respuesta.
    private const NOBODY = '$2y$12$72MooY2VQUQ1Wx6FoLQulu0R3yX1bEdqMACDc0zIUPPZq1N4Dr1r.';

    public function __construct(private Database $db, private DateTimeImmutable $now)
    {
    }

    public static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    public function attempt(string $email, string $password, string $ip): User
    {
        $email = mb_strtolower($email);
        $since = $this->now->modify(self::WINDOW);
        $failed = (int) $this->db->value(
            'SELECT COUNT(*) FROM login_attempts WHERE attempted_at > ? AND (email = ? OR ip = ?)',
            [$since, $email, $ip],
        );
        if ($failed >= self::MAX_ATTEMPTS) {
            throw new DomainError('Demasiados intentos. Espera un cuarto de hora y vuelve a probar');
        }

        $row = $this->db->one('SELECT * FROM users WHERE email = ? AND active', [$email]);
        if (!password_verify($password, $row['password_hash'] ?? self::NOBODY) || $row === null) {
            $this->db->insert('login_attempts', ['email' => $email, 'ip' => $ip, 'attempted_at' => $this->now]);
            throw new DomainError('El correo o la contraseña no son correctos');
        }
        $this->db->run('DELETE FROM login_attempts WHERE email = ? OR attempted_at < ?', [$email, $since]);

        return User::fromRow($row);
    }

    public function user(?int $id): ?User
    {
        // Se consulta en cada petición: si se desactiva a alguien, deja de tener acceso al momento.
        $row = $id === null ? null : $this->db->one('SELECT * FROM users WHERE id = ? AND active', [$id]);

        return $row === null ? null : User::fromRow($row);
    }
}
