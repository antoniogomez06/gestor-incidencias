<?php

declare(strict_types=1);

namespace Tests;

use App\Domain\BusinessHours;
use DateTimeImmutable;

final class BusinessHoursTest extends \PHPUnit\Framework\TestCase
{
    public function testSumaSoloHorasDeOficina(): void
    {
        $cases = [
            ['lunes por la mañana', '2027-01-11 10:00', 4, '2027-01-11 14:00'],
            ['a última hora salta al día siguiente', '2027-01-11 17:00', 4, '2027-01-12 12:00'],
            ['el viernes salta al lunes', '2027-01-15 17:00', 4, '2027-01-18 12:00'],
            ['de madrugada empieza a contar a las nueve', '2027-01-11 03:00', 4, '2027-01-11 13:00'],
            ['el domingo empieza a contar el lunes', '2027-01-17 12:00', 9, '2027-01-18 18:00'],
            ['tres días enteros', '2027-01-11 09:00', 27, '2027-01-13 18:00'],
        ];
        foreach ($cases as [$name, $from, $hours, $expected]) {
            self::assertSame($expected, $this->add([], $from, $hours), $name);
        }
    }

    public function testSaltaLosFestivos(): void
    {
        self::assertSame('2027-01-07 12:00', $this->add(['2027-01-06'], '2027-01-05 17:00', 4));
    }

    public function testElCambioDeHoraNoMueveElPlazo(): void
    {
        // El domingo 28 de marzo de 2027 tiene 23 horas.
        self::assertSame('2027-03-29 12:00', $this->add([], '2027-03-26 17:00', 4));
    }

    public function testCuentaLosMinutosEntreDosMomentos(): void
    {
        $hours = new BusinessHours();
        $between = static fn (string $a, string $b): int => $hours->between(new DateTimeImmutable($a), new DateTimeImmutable($b));
        self::assertSame(90, $between('2027-01-11 10:00', '2027-01-11 11:30'));
        self::assertSame(240, $between('2027-01-15 17:00', '2027-01-18 12:00'));
        self::assertSame(0, $between('2027-01-16 10:00', '2027-01-17 20:00'));
        self::assertSame(0, $between('2027-01-12 10:00', '2027-01-11 10:00'));
    }

    /** @param list<string> $holidays */
    private function add(array $holidays, string $from, int $hours): string
    {
        return (new BusinessHours($holidays))->add(new DateTimeImmutable($from), $hours * 60)->format('Y-m-d H:i');
    }
}
