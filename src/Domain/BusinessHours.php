<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * Suma y resta tiempo contando solo el horario de oficina: de lunes a viernes, de 9:00 a 18:00, sin
 * festivos. Una avería de cuatro horas que entra el viernes a las 17:00 vence el lunes a las 12:00.
 */
final readonly class BusinessHours
{
    public const OPENS = 9;
    public const CLOSES = 18;

    /** @param list<string> $holidays fechas AAAA-MM-DD */
    public function __construct(private array $holidays = [])
    {
    }

    public function add(DateTimeImmutable $from, int $minutes): DateTimeImmutable
    {
        $at = $this->nextOpening($from);
        while (true) {
            $left = $this->minutes($at, $at->setTime(self::CLOSES, 0));
            if ($minutes <= $left) {
                return $at->modify("+$minutes minutes");
            }
            $minutes -= $left;
            $at = $this->nextOpening($at->modify('+1 day')->setTime(self::OPENS, 0));
        }
    }

    /** Minutos de oficina que hay entre dos momentos. */
    public function between(DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        $total = 0;
        $at = $this->nextOpening($from);
        while ($at < $to) {
            $end = min($to, $at->setTime(self::CLOSES, 0));
            $total += $this->minutes($at, $end);
            $at = $this->nextOpening($at->modify('+1 day')->setTime(self::OPENS, 0));
        }

        return $total;
    }

    /** El mismo momento si está abierto; si no, la siguiente apertura. */
    private function nextOpening(DateTimeImmutable $at): DateTimeImmutable
    {
        $opens = $at->setTime(self::OPENS, 0);
        if ($at < $opens) {
            $at = $opens;
        } elseif ($at >= $at->setTime(self::CLOSES, 0)) {
            $at = $opens->modify('+1 day');
        }
        while ((int) $at->format('N') >= 6 || in_array($at->format('Y-m-d'), $this->holidays, true)) {
            $at = $at->modify('+1 day')->setTime(self::OPENS, 0);
        }

        return $at;
    }

    private function minutes(DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        return intdiv($to->getTimestamp() - $from->getTimestamp(), 60);
    }
}
