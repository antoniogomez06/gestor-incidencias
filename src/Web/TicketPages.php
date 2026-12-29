<?php

declare(strict_types=1);

namespace App\Web;

use App\Context;
use App\Domain\DomainError;
use App\Domain\Tickets;
use App\Http\Response;

final readonly class TicketPages
{
    private Tickets $tickets;

    public function __construct(private Context $page)
    {
        $this->tickets = new Tickets($page->db, $page->now);
    }

    public function home(): Response
    {
        return Response::redirect('/incidencias');
    }

    public function index(): Response
    {
        $request = $this->page->request;
        $filters = [
            'status' => $request->text('estado') ?: 'open',
            'priority' => $request->text('prioridad'),
            'technician' => $request->text('tecnico'),
            'customer' => $request->int('cliente'),
            'text' => $request->text('buscar'),
        ];

        return $this->page->render('tickets/index', 'Incidencias', [
            'filters' => $filters,
            'tickets' => $this->tickets->list($this->page->user, $filters),
            'technicians' => $this->technicians(),
            'customers' => $this->customers(),
        ]);
    }

    public function form(): Response
    {
        $user = $this->page->user;
        $equipment = $this->page->db->all(
            "SELECT e.id, e.customer_id, e.brand, e.model, e.serial, a.person
               FROM equipment e LEFT JOIN assignments a ON a.open_for = e.id
              WHERE e.status <> 'retired' AND (? OR e.customer_id = ?) ORDER BY a.person IS NULL, a.person, e.brand, e.model",
            [$user->isStaff(), $user->customerId],
        );

        return $this->page->render('tickets/form', 'Nueva incidencia', [
            'customers' => $this->customers(),
            'equipment' => $equipment,
            'selected' => $this->page->request->int('equipo'),
        ]);
    }

    public function create(): Response
    {
        $request = $this->page->request;
        $id = $this->tickets->open($this->page->user, [
            'customer_id' => $request->int('cliente'),
            'equipment_id' => $request->int('equipo'),
            'title' => $request->text('titulo'),
            'description' => $request->text('descripcion', 5000),
            'priority' => $request->text('prioridad') ?: 'normal',
        ]);

        return $this->page->redirect("/incidencias/$id", 'Incidencia abierta');
    }

    public function show(int $id): Response
    {
        $ticket = $this->tickets->find($id, $this->page->user);
        if ($ticket === null) {
            return $this->page->error(404, 'Esa incidencia no existe');
        }

        return $this->page->render('tickets/show', "#$id {$ticket['title']}", [
            'ticket' => $ticket,
            'events' => $this->tickets->events($id, $this->page->user),
            'technicians' => $this->technicians(),
        ]);
    }

    public function comment(int $id): Response
    {
        $internal = $this->page->request->text('interna') === '1';
        $this->tickets->comment($this->ticket($id), $this->page->user, $this->page->request->text('texto', 5000), $internal);

        return $this->page->redirect("/incidencias/$id", $internal ? 'Nota guardada' : 'Comentario enviado');
    }

    public function status(int $id): Response
    {
        $status = $this->page->request->text('estado');
        $this->tickets->changeStatus($this->ticket($id), $this->page->user, $status);

        return $this->page->redirect("/incidencias/$id", 'Estado: ' . mb_strtolower(Tickets::STATUSES[$status]));
    }

    public function take(int $id): Response
    {
        $this->ticket($id);
        $this->tickets->take($id, $this->page->user);

        return $this->page->redirect("/incidencias/$id", 'La incidencia es tuya');
    }

    public function assign(int $id): Response
    {
        $this->tickets->assign($this->ticket($id), $this->page->user, $this->page->request->int('tecnico') ?? 0);

        return $this->page->redirect("/incidencias/$id", 'Incidencia asignada');
    }

    public function priority(int $id): Response
    {
        $this->tickets->changePriority($this->ticket($id), $this->page->user, $this->page->request->text('prioridad'));

        return $this->page->redirect("/incidencias/$id", 'Prioridad cambiada');
    }

    /** @return array<string, mixed> */
    private function ticket(int $id): array
    {
        return $this->tickets->find($id, $this->page->user) ?? throw new DomainError('Esa incidencia no existe');
    }

    /** @return array<int, string> */
    private function technicians(): array
    {
        return $this->page->user->isStaff()
            ? $this->page->db->run("SELECT id, name FROM users WHERE active AND role <> 'customer' ORDER BY name")->fetchAll(\PDO::FETCH_KEY_PAIR)
            : [];
    }

    /** @return array<int, string> */
    private function customers(): array
    {
        return $this->page->user->isStaff()
            ? $this->page->db->run('SELECT id, name FROM customers ORDER BY name')->fetchAll(\PDO::FETCH_KEY_PAIR)
            : [];
    }
}
