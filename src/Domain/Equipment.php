<?php

declare(strict_types=1);

namespace App\Domain;

use App\Database;
use DateTimeImmutable;
use PDOException;

final class Equipment
{
    public const KINDS = [
        'desktop' => 'Sobremesa', 'laptop' => 'Portátil', 'server' => 'Servidor',
        'printer' => 'Impresora', 'network' => 'Red', 'other' => 'Otro',
    ];
    public const STATUSES = ['in_use' => 'En uso', 'stock' => 'En almacén', 'repair' => 'En reparación', 'retired' => 'Retirado'];

    private const SELECT = <<<'SQL'
        SELECT e.*, c.name AS customer, a.person, a.starts_on
          FROM equipment e
          JOIN customers c ON c.id = e.customer_id
          LEFT JOIN assignments a ON a.open_for = e.id
        SQL;

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @param array{customer?: ?int, status?: string, text?: string} $filters
     * @return list<array<string, mixed>>
     */
    public function list(User $user, array $filters = []): array
    {
        [$scope, $params] = $this->scope($user);
        $where = [$scope];
        if (isset(self::STATUSES[$filters['status'] ?? ''])) {
            $where[] = 'e.status = ?';
            $params[] = $filters['status'];
        } else {
            $where[] = "e.status <> 'retired'";
        }
        if (($filters['customer'] ?? null) !== null) {
            $where[] = 'e.customer_id = ?';
            $params[] = $filters['customer'];
        }
        $text = trim($filters['text'] ?? '');
        if ($text !== '') {
            $where[] = "CONCAT_WS(' ', e.brand, e.model, e.serial, e.hostname, a.person) LIKE ?";
            $params[] = '%' . addcslashes($text, '%_\\') . '%';
        }

        return $this->db->all(self::SELECT . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY c.name, e.kind, e.brand, e.model, e.id', $params);
    }

    /** @return array<string, mixed>|null */
    public function find(int $id, User $user): ?array
    {
        [$scope, $params] = $this->scope($user);

        return $this->db->one(self::SELECT . " WHERE e.id = ? AND $scope", [$id, ...$params]);
    }

    /** @return list<array<string, mixed>> */
    public function history(int $id): array
    {
        return $this->db->all('SELECT * FROM assignments WHERE equipment_id = ? ORDER BY starts_on DESC, id DESC', [$id]);
    }

    /** @return list<array<string, mixed>> */
    public function tickets(int $id): array
    {
        return $this->db->all('SELECT id, title, status, created_at FROM tickets WHERE equipment_id = ? ORDER BY id DESC LIMIT 20', [$id]);
    }

    /** @param array<string, mixed> $data */
    public function save(?int $id, array $data): int
    {
        if (!isset(self::KINDS[$data['kind']]) || $data['brand'] === '' || $data['model'] === '' || $data['serial'] === '') {
            throw new DomainError('Faltan datos: tipo, marca, modelo y número de serie son obligatorios');
        }
        if ($data['purchased_on'] !== null && $data['warranty_until'] !== null && $data['warranty_until'] < $data['purchased_on']) {
            throw new DomainError('La garantía no puede acabar antes de la compra');
        }
        try {
            if ($id === null) {
                return $this->db->insert('equipment', $data);
            }
            $set = implode(', ', array_map(static fn (string $column): string => "$column = ?", array_keys($data)));
            $this->db->run("UPDATE equipment SET $set WHERE id = ?", [...array_values($data), $id]);

            return $id;
        } catch (PDOException $error) {
            throw self::isDuplicate($error) ? new DomainError('Ese cliente ya tiene un equipo con ese número de serie') : $error;
        }
    }

    /** @param array<string, mixed> $equipment */
    public function handOver(array $equipment, string $person, DateTimeImmutable $on): void
    {
        if ($person === '') {
            throw new DomainError('Escribe a quién se entrega');
        }
        if ($equipment['status'] !== 'stock') {
            throw new DomainError('Solo se puede entregar un equipo que esté en el almacén');
        }
        $this->db->transaction(function () use ($equipment, $person, $on): void {
            try {
                $this->db->insert('assignments', ['equipment_id' => $equipment['id'], 'person' => $person, 'starts_on' => $on->format('Y-m-d')]);
            } catch (PDOException $error) {
                throw self::isDuplicate($error) ? new DomainError('Ese equipo ya lo tiene otra persona') : $error;
            }
            $this->db->run("UPDATE equipment SET status = 'in_use' WHERE id = ?", [$equipment['id']]);
        });
    }

    /** @param array<string, mixed> $equipment */
    public function takeBack(array $equipment, string $status, DateTimeImmutable $on): void
    {
        if (!in_array($status, ['stock', 'repair', 'retired'], true)) {
            throw new DomainError('Indica qué pasa con el equipo al devolverlo');
        }
        $day = $on->format('Y-m-d');
        if ($equipment['starts_on'] !== null && $day < $equipment['starts_on']) {
            throw new DomainError('No se puede devolver antes de haberlo entregado');
        }
        $this->db->transaction(function () use ($equipment, $status, $day): void {
            $this->db->run('UPDATE assignments SET ends_on = ? WHERE open_for = ?', [$day, $equipment['id']]);
            $this->db->run('UPDATE equipment SET status = ? WHERE id = ?', [$status, $equipment['id']]);
        });
    }

    /**
     * Guarda lo que manda el script de inventario. El número de serie dice si el equipo ya existe.
     *
     * @param array<string, mixed> $data
     */
    public function report(int $customerId, array $data, DateTimeImmutable $now): int
    {
        $this->db->run(
            <<<'SQL'
                INSERT INTO equipment (customer_id, kind, brand, model, serial, status, hostname, os, cpu, ram_gb, disk_gb, seen_at)
                VALUES (:customer, :kind, :brand, :model, :serial, 'in_use', :hostname, :os, :cpu, :ram, :disk, :seen) AS new
                ON DUPLICATE KEY UPDATE
                  id = LAST_INSERT_ID(equipment.id), hostname = new.hostname, os = new.os, cpu = new.cpu,
                  ram_gb = new.ram_gb, disk_gb = new.disk_gb, seen_at = new.seen_at
                SQL,
            [
                'customer' => $customerId, 'kind' => $data['kind'], 'brand' => $data['brand'], 'model' => $data['model'],
                'serial' => $data['serial'], 'hostname' => $data['hostname'], 'os' => $data['os'], 'cpu' => $data['cpu'],
                'ram' => $data['ram_gb'], 'disk' => $data['disk_gb'], 'seen' => $now,
            ],
        );

        return (int) $this->db->pdo->lastInsertId();
    }

    private static function isDuplicate(PDOException $error): bool
    {
        return ($error->errorInfo[1] ?? null) === 1062;
    }

    /** @return array{string, list<int>} */
    private function scope(User $user): array
    {
        return $user->isStaff() ? ['TRUE', []] : ['e.customer_id = ?', [(int) $user->customerId]];
    }
}
