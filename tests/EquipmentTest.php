<?php

declare(strict_types=1);

namespace Tests;

use App\Domain\Equipment;
use App\Domain\Reports;
use PDOException;

final class EquipmentTest extends TestCase
{
    public function testEntregarYDevolver(): void
    {
        $equipment = new Equipment($this->db);
        $id = $this->laptop();
        $equipment->handOver($this->item($id), 'Vicent', $this->on('2027-01-11'));
        self::assertSame(['in_use', 'Vicent'], [$this->item($id)['status'], $this->item($id)['person']]);
        $this->assertRejected('en el almacén', fn () => $equipment->handOver($this->item($id), 'Rosa', $this->on('2027-01-12')));

        $this->assertRejected('antes de haberlo entregado', fn () => $equipment->takeBack($this->item($id), 'stock', $this->on('2027-01-10')));
        $equipment->takeBack($this->item($id), 'stock', $this->on('2027-02-01'));
        $equipment->handOver($this->item($id), 'Rosa', $this->on('2027-02-02'));

        self::assertSame(['Rosa', 'Vicent'], array_column($equipment->history($id), 'person'));
        self::assertSame([null, '2027-02-01'], array_column($equipment->history($id), 'ends_on'));
    }

    public function testLaBaseDeDatosNoDejaQueLoTenganDosALaVez(): void
    {
        $id = $this->laptop();
        $this->db->insert('assignments', ['equipment_id' => $id, 'person' => 'Vicent', 'starts_on' => '2027-01-11']);
        $this->expectException(PDOException::class);
        $this->db->insert('assignments', ['equipment_id' => $id, 'person' => 'Rosa', 'starts_on' => '2027-01-12']);
    }

    public function testElNumeroDeSerieNoSeRepiteEnElMismoCliente(): void
    {
        $data = ['customer_id' => $this->clinic, 'kind' => 'laptop', 'brand' => 'HP', 'model' => 'G10', 'serial' => 'ABC123', 'purchased_on' => null, 'warranty_until' => null];
        $equipment = new Equipment($this->db);
        $equipment->save(null, $data);
        $this->assertRejected('número de serie', fn () => $equipment->save(null, $data));
        self::assertGreaterThan(0, $equipment->save(null, ['customer_id' => $this->school] + $data));
    }

    public function testInformes(): void
    {
        $laptop = $this->laptop();
        foreach (['2026-11-03', '2026-11-04', '2026-12-10'] as $day) {
            $this->open("$day 10:00", ['equipment_id' => $laptop]);
        }
        $this->db->run("UPDATE tickets SET status = 'closed', resolved_at = due_at + INTERVAL 1 MINUTE WHERE created_at < '2026-11-04'");
        $this->db->run("UPDATE equipment SET warranty_until = '2027-02-01' WHERE id = ?", [$laptop]);
        $reports = new Reports($this->db, $this->on('2027-01-11 10:00'));

        $months = array_column($reports->byMonth(), null, 'month');
        self::assertCount(12, $months);
        self::assertSame([2, 1], [(int) $months['2026-11-01']['opened'], (int) $months['2026-11-01']['solved']]);
        self::assertSame(0, (int) $months['2026-11-01']['on_time']);
        self::assertSame(0, (int) $months['2027-01-01']['opened']);

        self::assertSame(['open' => 2, 'unassigned' => 2, 'overdue' => 2, 'waiting' => 0], $reports->summary());
        self::assertSame([[$laptop, 3]], array_map(static fn (array $r): array => [$r['id'], $r['tickets']], $reports->troublesome()));
        self::assertSame([21], array_column($reports->warrantyEnding(), 'days'));
    }

    /** @return array<string, mixed> */
    private function item(int $id): array
    {
        return (new Equipment($this->db))->find($id, $this->ivan) ?? self::fail('No existe');
    }
}
