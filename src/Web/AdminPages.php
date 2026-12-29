<?php

declare(strict_types=1);

namespace App\Web;

use App\Context;
use App\Domain\DomainError;
use App\Domain\ErpNext;
use App\Domain\Reports;
use App\Domain\Tickets;
use App\Http\Response;
use App\View;

final readonly class AdminPages
{
    public function __construct(private Context $page)
    {
    }

    public function reports(): Response
    {
        $reports = new Reports($this->page->db, $this->page->now);

        return $this->page->render('reports', 'Informes', [
            'summary' => $reports->summary(),
            'months' => $reports->byMonth(),
            'technicians' => $reports->byTechnician(),
            'troublesome' => $reports->troublesome(),
            'warranties' => $reports->warrantyEnding(),
        ]);
    }

    public function ticketsCsv(): Response
    {
        $rows = static function (iterable $tickets): iterable {
            foreach ($tickets as $t) {
                yield [
                    $t['id'], $t['customer'], $t['title'], Tickets::PRIORITIES[$t['priority']], Tickets::STATUSES[$t['status']],
                    $t['technician'], $t['serial'], View::dateTime($t['created_at']), View::dateTime($t['due_at']),
                    $t['resolved_at'] === null ? null : View::dateTime($t['resolved_at']),
                ];
            }
        };
        $header = ['Número', 'Cliente', 'Título', 'Prioridad', 'Estado', 'Técnico', 'Equipo', 'Abierta', 'Vence', 'Resuelta'];

        return Response::csv('incidencias.csv', $header, $rows((new Reports($this->page->db, $this->page->now))->ticketsForExport()));
    }

    public function customers(): Response
    {
        return $this->page->render('customers', 'Clientes', [
            'customers' => $this->page->db->all(
                "SELECT c.*,
                        (SELECT COUNT(*) FROM equipment e WHERE e.customer_id = c.id AND e.status <> 'retired') AS equipment,
                        (SELECT COUNT(*) FROM tickets t WHERE t.customer_id = c.id AND t.status IN ('new', 'in_progress', 'waiting')) AS open,
                        (SELECT MAX(used_at) FROM api_tokens k WHERE k.customer_id = c.id) AS inventory_at
                   FROM customers c ORDER BY c.name",
            ),
        ]);
    }

    public function import(): Response
    {
        $config = $this->page->config;
        $done = (new ErpNext($config->erpUrl, $config->erpKey, $config->erpSecret))->importCustomers($this->page->db);

        return $this->page->redirect('/clientes', "Clientes nuevos: {$done['created']}. Actualizados: {$done['updated']}");
    }

    /** Crea la clave que usa el script de inventario. Solo se enseña esta vez. */
    public function token(int $id): Response
    {
        $name = $this->page->db->value('SELECT name FROM customers WHERE id = ?', [$id]);
        if ($name === false) {
            throw new DomainError('Ese cliente no existe');
        }
        $token = bin2hex(random_bytes(24));
        $this->page->db->insert('api_tokens', ['customer_id' => $id, 'token_hash' => hash('sha256', $token), 'created_at' => $this->page->now]);

        return $this->page->redirect('/clientes', "Clave de inventario para $name (cópiala ahora, no se vuelve a enseñar): $token");
    }
}
