<?php

declare(strict_types=1);

namespace App\Http;

final readonly class Response
{
    /** @param array<string, string> $headers */
    public function __construct(public string $body = '', public int $status = 200, public array $headers = [])
    {
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($body, $status, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    public static function redirect(string $path): self
    {
        return new self('', 303, ['Location' => $path]);
    }

    /** @param array<string, mixed> $data */
    public static function json(array $data, int $status = 200): self
    {
        return new self(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $status, ['Content-Type' => 'application/json']);
    }

    /**
     * Un CSV que Excel abre bien en español: separado por punto y coma y con la marca de UTF-8.
     *
     * @param list<string> $header
     * @param iterable<list<string|int|null>> $rows
     */
    public static function csv(string $filename, array $header, iterable $rows): self
    {
        $file = fopen('php://temp', 'r+');
        fwrite($file, "\u{FEFF}");
        fputcsv($file, $header, ';', '"', '');
        foreach ($rows as $row) {
            // Una celda que empieza por = + - @ Excel la ejecuta como fórmula. Con una comilla delante, no.
            $safe = array_map(static fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'$v" : $v, $row);
            fputcsv($file, $safe, ';', '"', '');
        }
        rewind($file);

        return new self((string) stream_get_contents($file), 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
        ]);
    }

    public function send(): void
    {
        http_response_code($this->status);
        $common = [
            'Content-Security-Policy' => "default-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'",
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'same-origin',
            'Cache-Control' => 'no-store',
        ];
        foreach ([...$common, ...$this->headers] as $name => $value) {
            header("$name: $value");
        }
        echo $this->body;
    }
}
