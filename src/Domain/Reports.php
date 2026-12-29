<?php

declare(strict_types=1);

namespace App\Domain;

use App\Database;
use DateTimeImmutable;

/** Las cuentas las hace MySQL. Aquí solo hay consultas. */
final readonly class Reports
{
    public function __construct(private Database $db, private DateTimeImmutable $now)
    {
    }

    /** @return array{open: int, unassigned: int, overdue: int, waiting: int} */
    public function summary(): array
    {
        $row = $this->db->one(
            <<<'SQL'
                SELECT COUNT(*) AS open,
                       COALESCE(SUM(assigned_to IS NULL), 0) AS unassigned,
                       COALESCE(SUM(status <> 'waiting' AND due_at < ?), 0) AS overdue,
                       COALESCE(SUM(status = 'waiting'), 0) AS waiting
                  FROM tickets WHERE status IN ('new', 'in_progress', 'waiting')
                SQL,
            [$this->now],
        );

        return array_map(intval(...), $row);
    }

    /**
     * Entradas y salidas de los últimos doce meses. La lista de meses se genera en la consulta para
     * que salgan también los que no tuvieron ninguna.
     *
     * @return list<array<string, mixed>>
     */
    public function byMonth(): array
    {
        return $this->db->all(
            <<<'SQL'
                WITH RECURSIVE months (first) AS (
                  SELECT CAST(DATE_FORMAT(? - INTERVAL 11 MONTH, '%Y-%m-01') AS DATE)
                  UNION ALL
                  SELECT first + INTERVAL 1 MONTH FROM months WHERE first + INTERVAL 1 MONTH <= ?
                ),
                opened AS (SELECT DATE_FORMAT(created_at, '%Y-%m-01') AS month, COUNT(*) AS total FROM tickets GROUP BY month),
                solved AS (
                  SELECT DATE_FORMAT(resolved_at, '%Y-%m-01') AS month, COUNT(*) AS total, SUM(resolved_at <= due_at) AS on_time
                    FROM tickets WHERE resolved_at IS NOT NULL GROUP BY month
                )
                SELECT m.first AS month, COALESCE(o.total, 0) AS opened, COALESCE(s.total, 0) AS solved,
                       ROUND(100 * s.on_time / s.total) AS on_time
                  FROM months m
                  LEFT JOIN opened o ON o.month = m.first
                  LEFT JOIN solved s ON s.month = m.first
                 ORDER BY m.first
                SQL,
            [$this->now, $this->now],
        );
    }

    /** @return list<array<string, mixed>> */
    public function byTechnician(): array
    {
        return $this->db->all(
            <<<'SQL'
                SELECT u.name,
                       SUM(t.status IN ('new', 'in_progress', 'waiting')) AS open,
                       SUM(t.resolved_at IS NOT NULL) AS solved,
                       ROUND(100 * SUM(t.resolved_at <= t.due_at) / NULLIF(SUM(t.resolved_at IS NOT NULL), 0)) AS on_time
                  FROM users u
                  JOIN tickets t ON t.assigned_to = u.id AND t.created_at >= ? - INTERVAL 12 MONTH
                 GROUP BY u.id, u.name
                 ORDER BY solved DESC, u.name
                SQL,
            [$this->now],
        );
    }

    /**
     * Equipos que más averías dan, comparados con los demás del mismo cliente.
     *
     * @return list<array<string, mixed>>
     */
    public function troublesome(): array
    {
        return $this->db->all(
            <<<'SQL'
                WITH counted AS (
                  SELECT e.id, e.customer_id, CONCAT(e.brand, ' ', e.model) AS equipment, e.serial, e.purchased_on, COUNT(*) AS tickets
                    FROM equipment e JOIN tickets t ON t.equipment_id = e.id
                   WHERE t.created_at >= ? - INTERVAL 12 MONTH AND e.status <> 'retired'
                   GROUP BY e.id
                ),
                ranked AS (
                  SELECT *, RANK() OVER (PARTITION BY customer_id ORDER BY tickets DESC) AS position,
                         AVG(tickets) OVER (PARTITION BY customer_id) AS average
                    FROM counted
                )
                SELECT r.*, c.name AS customer FROM ranked r JOIN customers c ON c.id = r.customer_id
                 WHERE r.position = 1 AND r.tickets >= 3
                 ORDER BY r.tickets DESC, c.name LIMIT 10
                SQL,
            [$this->now],
        );
    }

    /** @return list<array<string, mixed>> */
    public function warrantyEnding(int $days = 90): array
    {
        $today = $this->now->format('Y-m-d');

        return $this->db->all(
            <<<'SQL'
                SELECT e.id, CONCAT(e.brand, ' ', e.model) AS equipment, e.serial, e.warranty_until, c.name AS customer,
                       DATEDIFF(e.warranty_until, ?) AS days
                  FROM equipment e JOIN customers c ON c.id = e.customer_id
                 WHERE e.status <> 'retired' AND e.warranty_until BETWEEN ? AND ? + INTERVAL ? DAY
                 ORDER BY e.warranty_until, c.name
                SQL,
            [$today, $today, $today, $days],
        );
    }

    /** @return iterable<array<string, mixed>> */
    public function ticketsForExport(): iterable
    {
        return $this->db->run(
            <<<'SQL'
                SELECT t.id, c.name AS customer, t.title, t.priority, t.status, u.name AS technician, e.serial,
                       t.created_at, t.due_at, t.resolved_at
                  FROM tickets t
                  JOIN customers c ON c.id = t.customer_id
                  LEFT JOIN users u ON u.id = t.assigned_to
                  LEFT JOIN equipment e ON e.id = t.equipment_id
                 ORDER BY t.id
                SQL,
        );
    }
}
