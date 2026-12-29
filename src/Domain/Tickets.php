<?php

declare(strict_types=1);

namespace App\Domain;

use App\Database;
use DateTimeImmutable;

final class Tickets
{
    public const PRIORITIES = ['urgent' => 'Urgente', 'high' => 'Alta', 'normal' => 'Normal', 'low' => 'Baja'];
    public const STATUSES = [
        'new' => 'Nueva',
        'in_progress' => 'En curso',
        'waiting' => 'Esperando al cliente',
        'resolved' => 'Resuelta',
        'closed' => 'Cerrada',
    ];

    /** Plazo para resolver, en horas de oficina. */
    public const HOURS = ['urgent' => 4, 'high' => 9, 'normal' => 27, 'low' => 45];

    /** A qué estados se puede pasar desde cada uno. */
    private const NEXT = [
        'new' => ['in_progress', 'waiting', 'resolved'],
        'in_progress' => ['waiting', 'resolved'],
        'waiting' => ['in_progress', 'resolved'],
        'resolved' => ['closed', 'in_progress'],
        'closed' => [],
    ];

    private const SELECT = <<<'SQL'
        SELECT t.*, c.name AS customer, a.name AS technician, u.name AS author,
               e.serial, e.kind AS equipment_kind, CONCAT(e.brand, ' ', e.model) AS equipment
          FROM tickets t
          JOIN customers c ON c.id = t.customer_id
          JOIN users u ON u.id = t.created_by
          LEFT JOIN users a ON a.id = t.assigned_to
          LEFT JOIN equipment e ON e.id = t.equipment_id
        SQL;

    private readonly DateTimeImmutable $now;
    private ?BusinessHours $hours = null;

    public function __construct(private readonly Database $db, ?DateTimeImmutable $now = null)
    {
        $this->now = $now ?? new DateTimeImmutable();
    }

    /** @return list<string> */
    public static function nextStatuses(string $status): array
    {
        return self::NEXT[$status];
    }

    /** @param array{customer_id: ?int, equipment_id: ?int, title: string, description: string, priority: string} $data */
    public function open(User $by, array $data): int
    {
        // Un cliente solo puede abrir incidencias de su empresa, mande lo que mande el formulario.
        $customer = $by->isStaff() ? $data['customer_id'] : $by->customerId;
        if ($customer === null || !$this->db->value('SELECT 1 FROM customers WHERE id = ?', [$customer])) {
            throw new DomainError('Elige un cliente');
        }
        if ($data['title'] === '' || $data['description'] === '') {
            throw new DomainError('Escribe un título y cuenta qué pasa');
        }
        if (!isset(self::PRIORITIES[$data['priority']])) {
            throw new DomainError('Esa prioridad no existe');
        }
        $equipment = $data['equipment_id'];
        if ($equipment !== null && !$this->db->value('SELECT 1 FROM equipment WHERE id = ? AND customer_id = ?', [$equipment, $customer])) {
            throw new DomainError('Ese equipo no es de ese cliente');
        }

        return $this->db->insert('tickets', [
            'customer_id' => $customer,
            'equipment_id' => $equipment,
            'title' => $data['title'],
            'description' => $data['description'],
            'priority' => $data['priority'],
            'created_by' => $by->id,
            'created_at' => $this->now,
            'due_at' => $this->hours()->add($this->now, self::HOURS[$data['priority']] * 60),
        ]);
    }

    /** @return array<string, mixed>|null null también si existe pero esa persona no puede verla */
    public function find(int $id, User $user): ?array
    {
        [$scope, $params] = $this->scope($user);

        return $this->db->one(self::SELECT . " WHERE t.id = ? AND $scope", [$id, ...$params]);
    }

    /**
     * @param array{status?: string, priority?: string, technician?: string, customer?: ?int, text?: string} $filters
     * @return list<array<string, mixed>>
     */
    public function list(User $user, array $filters = [], int $limit = 200): array
    {
        [$scope, $params] = $this->scope($user);
        $where = [$scope];

        $status = $filters['status'] ?? 'open';
        if ($status === 'open') {
            $where[] = "t.status IN ('new', 'in_progress', 'waiting')";
        } elseif ($status === 'overdue') {
            $where[] = "t.status IN ('new', 'in_progress') AND t.due_at < ?";
            $params[] = $this->now;
        } elseif (isset(self::STATUSES[$status])) {
            $where[] = 't.status = ?';
            $params[] = $status;
        }
        if (isset(self::PRIORITIES[$filters['priority'] ?? ''])) {
            $where[] = 't.priority = ?';
            $params[] = $filters['priority'];
        }
        $technician = $filters['technician'] ?? '';
        if ($technician === 'none') {
            $where[] = 't.assigned_to IS NULL';
        } elseif (ctype_digit($technician)) {
            $where[] = 't.assigned_to = ?';
            $params[] = (int) $technician;
        }
        if (($filters['customer'] ?? null) !== null) {
            $where[] = 't.customer_id = ?';
            $params[] = $filters['customer'];
        }
        $text = trim($filters['text'] ?? '');
        if (ctype_digit(ltrim($text, '#'))) {
            $where[] = 't.id = ?';
            $params[] = (int) ltrim($text, '#');
        } elseif ($text !== '') {
            $where[] = "(MATCH (t.title, t.description) AGAINST (?) OR c.name LIKE ? OR e.serial = ?)";
            array_push($params, $text, '%' . addcslashes($text, '%_\\') . '%', $text);
        }

        // Primero lo que vence antes. Lo que espera al cliente va detrás: ahí no podemos hacer nada.
        return $this->db->all(
            self::SELECT . ' WHERE ' . implode(' AND ', $where)
            . " ORDER BY t.status IN ('resolved', 'closed'), t.status = 'waiting', t.due_at, t.id LIMIT $limit",
            $params,
        );
    }

    /** @return list<array<string, mixed>> */
    public function events(int $ticketId, User $user): array
    {
        $internal = $user->isStaff() ? '' : "AND e.kind <> 'note'";

        return $this->db->all(
            "SELECT e.*, u.name AS author, u.role FROM ticket_events e JOIN users u ON u.id = e.user_id
              WHERE e.ticket_id = ? $internal ORDER BY e.id",
            [$ticketId],
        );
    }

    /** @param array<string, mixed> $ticket */
    public function comment(array $ticket, User $by, string $body, bool $internal): void
    {
        if ($body === '') {
            throw new DomainError('Escribe algo antes de enviarlo');
        }
        if ($ticket['status'] === 'closed') {
            throw new DomainError('Esta incidencia está cerrada. Abre una nueva');
        }
        $this->db->transaction(function () use ($ticket, $by, $body, $internal): void {
            $this->log($ticket['id'], $by, $internal && $by->isStaff() ? 'note' : 'comment', $body);
            // Si era el cliente quien tenía que contestar, el plazo vuelve a correr.
            if (!$by->isStaff() && $ticket['status'] === 'waiting') {
                $this->changeStatus($ticket, $by, 'in_progress');
            }
        });
    }

    /** @param array<string, mixed> $ticket */
    public function changeStatus(array $ticket, User $by, string $status): void
    {
        $from = $ticket['status'];
        if (!in_array($status, self::NEXT[$from], true)) {
            throw new DomainError(sprintf('No se puede pasar de «%s» a «%s»', self::STATUSES[$from], self::STATUSES[$status] ?? $status));
        }
        $reopens = $from === 'resolved' && $status === 'in_progress';
        $answers = $from === 'waiting' && $status === 'in_progress';
        if (!$by->isStaff() && !$reopens && !$answers && $status !== 'closed') {
            throw new DomainError('Eso lo cambia el equipo técnico');
        }

        $due = Database::local($ticket['due_at']);
        if ($from === 'waiting') {
            // El tiempo que hemos estado esperando al cliente no cuenta: se añade al plazo.
            $waited = $this->hours()->between(Database::local($ticket['waiting_since']), $this->now);
            $due = $this->hours()->add($due, $waited);
        } elseif ($reopens) {
            $due = $this->hours()->add($this->now, self::HOURS[$ticket['priority']] * 60);
        }

        $this->db->transaction(function () use ($ticket, $by, $from, $status, $due): void {
            // Con "AND status = ?" solo se cambia si nadie lo ha hecho antes, aunque lleguen dos a la vez.
            $changed = $this->db->run(
                'UPDATE tickets SET status = ?, due_at = ?, waiting_since = ?, resolved_at = ? WHERE id = ? AND status = ?',
                [
                    $status,
                    $due,
                    $status === 'waiting' ? $this->now : null,
                    match ($status) {
                        'resolved' => $this->now,
                        'closed' => $ticket['resolved_at'],
                        default => null,
                    },
                    $ticket['id'],
                    $from,
                ],
            )->rowCount();
            if ($changed === 0) {
                throw new DomainError('Otra persona acaba de cambiar esta incidencia. Vuelve a cargarla');
            }
            $this->log($ticket['id'], $by, 'status', $status);
        });
    }

    /** Un técnico se queda una incidencia libre. Si dos lo intentan a la vez, solo lo consigue uno. */
    public function take(int $ticketId, User $by): void
    {
        $this->db->transaction(function () use ($ticketId, $by): void {
            $taken = $this->db->run(
                "UPDATE tickets SET assigned_to = ? WHERE id = ? AND assigned_to IS NULL AND status NOT IN ('resolved', 'closed')",
                [$by->id, $ticketId],
            )->rowCount();
            if ($taken === 0) {
                throw new DomainError('Ya se la ha quedado otra persona');
            }
            $this->log($ticketId, $by, 'assigned', $by->name);
        });
    }

    /** @param array<string, mixed> $ticket */
    public function assign(array $ticket, User $by, int $technicianId): void
    {
        $name = $this->db->value("SELECT name FROM users WHERE id = ? AND active AND role <> 'customer'", [$technicianId]);
        if ($name === false) {
            throw new DomainError('Esa persona no es del equipo técnico');
        }
        if ($ticket['assigned_to'] === $technicianId) {
            return;
        }
        $this->db->transaction(function () use ($ticket, $by, $technicianId, $name): void {
            $this->db->run('UPDATE tickets SET assigned_to = ? WHERE id = ?', [$technicianId, $ticket['id']]);
            $this->log($ticket['id'], $by, 'assigned', $name);
        });
    }

    /** @param array<string, mixed> $ticket */
    public function changePriority(array $ticket, User $by, string $priority): void
    {
        if (!isset(self::PRIORITIES[$priority]) || in_array($ticket['status'], ['resolved', 'closed'], true)) {
            throw new DomainError('No se puede cambiar la prioridad');
        }
        if ($priority === $ticket['priority']) {
            return;
        }
        // Se mueve el plazo lo que cambian las horas, para respetar lo que ya se hubiera pausado.
        $old = $this->hours()->add(Database::local($ticket['created_at']), self::HOURS[$ticket['priority']] * 60);
        $paused = $this->hours()->between($old, Database::local($ticket['due_at']));
        $due = $this->hours()->add(Database::local($ticket['created_at']), self::HOURS[$priority] * 60 + $paused);
        $this->db->transaction(function () use ($ticket, $by, $priority, $due): void {
            $this->db->run('UPDATE tickets SET priority = ?, due_at = ? WHERE id = ?', [$priority, $due, $ticket['id']]);
            $this->log($ticket['id'], $by, 'priority', $priority);
        });
    }

    private function log(int $ticketId, User $by, string $kind, string $body): void
    {
        $this->db->insert('ticket_events', [
            'ticket_id' => $ticketId, 'user_id' => $by->id, 'kind' => $kind, 'body' => $body, 'created_at' => $this->now,
        ]);
    }

    /** @return array{string, list<int>} */
    private function scope(User $user): array
    {
        return $user->isStaff() ? ['TRUE', []] : ['t.customer_id = ?', [(int) $user->customerId]];
    }

    private function hours(): BusinessHours
    {
        return $this->hours ??= new BusinessHours(array_column($this->db->all('SELECT day FROM holidays'), 'day'));
    }
}
