<?php

declare(strict_types=1);

namespace App\Web;

use App\Context;
use App\Domain\DomainError;
use App\Domain\Equipment;
use App\Http\Response;
use DateTimeImmutable;

final readonly class EquipmentPages
{
    private Equipment $equipment;

    public function __construct(private Context $page)
    {
        $this->equipment = new Equipment($page->db);
    }

    public function index(): Response
    {
        $request = $this->page->request;
        $filters = ['customer' => $request->int('cliente'), 'status' => $request->text('estado'), 'text' => $request->text('buscar')];

        return $this->page->render('equipment/index', 'Equipos', [
            'filters' => $filters,
            'equipment' => $this->equipment->list($this->page->user, $filters),
            'customers' => $this->customers(),
        ]);
    }

    public function show(int $id): Response
    {
        $item = $this->equipment->find($id, $this->page->user);
        if ($item === null) {
            return $this->page->error(404, 'Ese equipo no existe');
        }

        return $this->page->render('equipment/show', "{$item['brand']} {$item['model']}", [
            'item' => $item,
            'history' => $this->equipment->history($id),
            'tickets' => $this->equipment->tickets($id),
        ]);
    }

    public function form(int $id): Response
    {
        $item = $id === 0 ? [] : $this->item($id);

        return $this->page->render('equipment/form', $item === [] ? 'Nuevo equipo' : 'Editar equipo', ['item' => $item, 'customers' => $this->customers()]);
    }

    public function create(): Response
    {
        $customer = $this->page->request->int('cliente');
        if ($customer === null || !isset($this->customers()[$customer])) {
            throw new DomainError('Elige un cliente');
        }
        $id = $this->equipment->save(null, ['customer_id' => $customer] + $this->input());

        return $this->page->redirect("/equipos/$id", 'Equipo dado de alta');
    }

    public function update(int $id): Response
    {
        $this->item($id);
        $this->equipment->save($id, $this->input());

        return $this->page->redirect("/equipos/$id", 'Cambios guardados');
    }

    public function handOver(int $id): Response
    {
        $person = $this->page->request->text('persona', 100);
        $this->equipment->handOver($this->item($id), $person, $this->day());

        return $this->page->redirect("/equipos/$id", "Entregado a $person");
    }

    public function takeBack(int $id): Response
    {
        $this->equipment->takeBack($this->item($id), $this->page->request->text('estado'), $this->day());

        return $this->page->redirect("/equipos/$id", 'Devolución apuntada');
    }

    private function day(): DateTimeImmutable
    {
        $day = $this->page->request->date('fecha') ?? throw new DomainError('Esa fecha no es válida');

        return new DateTimeImmutable($day);
    }

    /** @return array<string, mixed> */
    private function input(): array
    {
        $request = $this->page->request;

        return [
            'kind' => $request->text('tipo'),
            'brand' => $request->text('marca', 60),
            'model' => $request->text('modelo', 80),
            'serial' => mb_strtoupper($request->text('serie', 80)),
            'hostname' => $request->text('nombre', 80) ?: null,
            'os' => $request->text('sistema', 100) ?: null,
            'purchased_on' => $request->date('compra'),
            'warranty_until' => $request->date('garantia'),
        ];
    }

    /** @return array<string, mixed> */
    private function item(int $id): array
    {
        return $this->equipment->find($id, $this->page->user) ?? throw new DomainError('Ese equipo no existe');
    }

    /** @return array<int, string> */
    private function customers(): array
    {
        return $this->page->user->isStaff()
            ? $this->page->db->run('SELECT id, name FROM customers ORDER BY name')->fetchAll(\PDO::FETCH_KEY_PAIR)
            : [];
    }
}
