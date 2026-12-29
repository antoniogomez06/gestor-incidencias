<?php

declare(strict_types=1);

namespace App\Http;

/** La sesión del navegador. En los tests se le pasa un array normal. */
final class Session
{
    /** @param array<string, mixed> $data */
    private function __construct(private array &$data, private readonly bool $native)
    {
    }

    public static function start(bool $https): self
    {
        session_name('gestor');
        session_start([
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'cookie_secure' => $https,
            'use_strict_mode' => true,
        ]);

        return new self($_SESSION, true);
    }

    /** @param array<string, mixed> $data */
    public static function fake(array &$data): self
    {
        return new self($data, false);
    }

    public function userId(): ?int
    {
        return $this->data['user'] ?? null;
    }

    public function logIn(int $userId): void
    {
        // Identificador nuevo al entrar: si alguien conocía el anterior, ya no le sirve.
        $this->renew();
        $this->data = ['user' => $userId];
    }

    public function logOut(): void
    {
        $this->data = [];
        $this->renew();
    }

    /** Cada formulario lleva esta clave. Otra web puede mandar un formulario aquí, pero no sabe la clave. */
    public function csrf(): string
    {
        return $this->data['csrf'] ??= bin2hex(random_bytes(32));
    }

    public function isValidCsrf(string $token): bool
    {
        return hash_equals($this->csrf(), $token);
    }

    public function flash(string $message, bool $error = false): void
    {
        $this->data['flash'] = ['text' => $message, 'error' => $error];
    }

    /** @return array{text: string, error: bool}|null */
    public function takeFlash(): ?array
    {
        $flash = $this->data['flash'] ?? null;
        unset($this->data['flash']);

        return $flash;
    }

    private function renew(): void
    {
        if ($this->native) {
            session_regenerate_id(true);
        }
    }
}
