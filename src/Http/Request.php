<?php

declare(strict_types=1);

namespace App\Http;

final readonly class Request
{
    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $body
     */
    public function __construct(
        public string $method,
        public string $path,
        public array $query = [],
        public array $body = [],
        public string $raw = '',
        public ?string $bearer = null,
        public string $ip = '127.0.0.1',
    ) {
    }

    public static function fromGlobals(): self
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';

        return new self(
            method: $_SERVER['REQUEST_METHOD'] ?? 'GET',
            path: rtrim(rawurldecode($path), '/') ?: '/',
            query: $_GET,
            body: $_POST,
            raw: (string) file_get_contents('php://input', length: 64 * 1024),
            bearer: preg_match('/^Bearer (\S+)$/', $header, $match) ? $match[1] : null,
            ip: $_SERVER['REMOTE_ADDR'] ?? '',
        );
    }

    /** Un texto del formulario, sin espacios alrededor y con un largo máximo. */
    public function text(string $name, int $max = 140): string
    {
        $value = $this->body[$name] ?? $this->query[$name] ?? '';

        return is_string($value) ? mb_substr(trim(str_replace("\r\n", "\n", $value)), 0, $max) : '';
    }

    public function int(string $name): ?int
    {
        $value = $this->text($name, 10);

        return ctype_digit($value) ? (int) $value : null;
    }

    public function date(string $name): ?string
    {
        $value = $this->text($name, 10);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $value : null;
    }
}
