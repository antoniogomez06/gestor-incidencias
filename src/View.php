<?php

declare(strict_types=1);

namespace App;

use App\Domain\Tickets;
use DateTimeImmutable;

/** Plantillas en PHP y lo que usan para dar formato. */
final class View
{
    private const MONTHS = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    /** @param array<string, mixed> $data */
    public static function render(string $template, array $data): string
    {
        return (static function (string $file, array $data): string {
            extract($data, EXTR_SKIP);
            ob_start();
            require $file;

            return (string) ob_get_clean();
        })(dirname(__DIR__) . "/templates/$template.php", $data);
    }

    /** Todo lo que sale en una página pasa por aquí. Lo que escriba un usuario no puede ser HTML. */
    public static function e(string|int|float|null $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function text(string $value): string
    {
        return nl2br(self::e($value));
    }

    public static function day(?string $date): string
    {
        return $date === null ? '' : self::format(new DateTimeImmutable($date), false);
    }

    public static function dateTime(string $utc): string
    {
        return self::format(Database::local($utc), true);
    }

    public static function month(string $date): string
    {
        return self::MONTHS[(int) substr($date, 5, 2) - 1];
    }

    private static function format(DateTimeImmutable $date, bool $time): string
    {
        $day = $date->format('j') . ' ' . self::MONTHS[(int) $date->format('n') - 1] . ' ' . $date->format('Y');

        return $time ? $day . ', ' . $date->format('G:i') : $day;
    }

    /** "3 h", "2 días". */
    public static function span(int $seconds): string
    {
        $minutes = intdiv(abs($seconds), 60);

        return match (true) {
            $minutes < 60 => "$minutes min",
            $minutes < 48 * 60 => intdiv($minutes, 60) . ' h',
            default => intdiv($minutes, 24 * 60) . ' días',
        };
    }

    /**
     * Cómo va una incidencia de tiempo, y de qué color se pinta.
     *
     * @param array<string, mixed> $ticket
     * @return array{string, string} clase y texto
     */
    public static function deadline(array $ticket, DateTimeImmutable $now): array
    {
        if ($ticket['resolved_at'] !== null) {
            $late = $ticket['resolved_at'] > $ticket['due_at'];

            return $late ? ['done', 'Resuelta fuera de plazo'] : ['done', 'Resuelta a tiempo'];
        }
        if ($ticket['status'] === 'waiting') {
            return ['waiting', 'En pausa'];
        }
        $left = Database::local($ticket['due_at'])->getTimestamp() - $now->getTimestamp();

        return $left < 0 ? ['late', 'Hace ' . self::span($left)] : ['open', 'En ' . self::span($left)];
    }

    /** @param array<string, mixed> $event */
    public static function event(array $event): string
    {
        return match ($event['kind']) {
            'status' => 'cambió el estado a «' . Tickets::STATUSES[$event['body']] . '»',
            'priority' => 'cambió la prioridad a «' . Tickets::PRIORITIES[$event['body']] . '»',
            'assigned' => $event['body'] === $event['author'] ? 'se la ha quedado' : "se la ha asignado a {$event['body']}",
            default => '',
        };
    }
}
