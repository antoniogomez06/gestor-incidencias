<?php

declare(strict_types=1);

namespace Tests;

use App\Database;
use App\Domain\Tickets;
use App\Domain\User;

final class TicketsTest extends TestCase
{
    public function testElPlazoSaleDeLaPrioridad(): void
    {
        self::assertSame('2027-01-18 12:00', $this->due($this->open('2027-01-15 17:00', ['priority' => 'urgent'])));
        self::assertSame('2027-01-20 17:00', $this->due($this->open('2027-01-15 17:00', ['priority' => 'normal'])));
    }

    public function testUnClienteSoloTrabajaConLoSuyo(): void
    {
        $laptop = $this->laptop($this->school);
        // Aunque cambie el cliente en el formulario, la incidencia es de su empresa.
        $id = $this->open('2027-01-11 10:00', ['customer_id' => $this->school]);
        self::assertSame($this->clinic, $this->ticket($id)['customer_id']);
        $this->assertRejected('no es de ese cliente', fn () => $this->open('2027-01-11 10:00', ['equipment_id' => $laptop]));

        $other = $this->open('2027-01-11 10:00', ['customer_id' => $this->school], $this->ivan);
        $tickets = $this->tickets('2027-01-11 11:00');
        self::assertNull($tickets->find($other, $this->patient));
        self::assertSame([$id], array_column($tickets->list($this->patient), 'id'));
    }

    public function testLasNotasInternasNoLasVeElCliente(): void
    {
        $id = $this->open('2027-01-11 10:00');
        $tickets = $this->tickets('2027-01-11 11:00');
        $tickets->comment($this->ticket($id), $this->ivan, 'Ya le pasó en marzo', internal: true);
        $tickets->comment($this->ticket($id), $this->ivan, 'Lo miramos hoy', internal: false);
        // Si un cliente marcara la casilla a mano, su comentario sigue siendo un comentario.
        $tickets->comment($this->ticket($id), $this->patient, 'Gracias', internal: true);

        self::assertSame(['Lo miramos hoy', 'Gracias'], array_column($tickets->events($id, $this->patient), 'body'));
        self::assertCount(3, $tickets->events($id, $this->ivan));
    }

    public function testMientrasSeEsperaAlClienteElPlazoNoCorre(): void
    {
        $id = $this->open('2027-01-11 10:00', ['priority' => 'urgent']);
        self::assertSame('2027-01-11 14:00', $this->due($id));

        $this->tickets('2027-01-11 11:00')->changeStatus($this->ticket($id), $this->ivan, 'waiting');
        // El cliente contesta al día siguiente. Han pasado ocho horas de oficina.
        $this->tickets('2027-01-12 10:00')->comment($this->ticket($id), $this->patient, 'Ya lo he probado', internal: false);

        self::assertSame('in_progress', $this->ticket($id)['status']);
        self::assertSame('2027-01-12 13:00', $this->due($id));
    }

    public function testSoloSePasaALosEstadosPermitidos(): void
    {
        $id = $this->open('2027-01-11 10:00');
        $tickets = $this->tickets('2027-01-11 11:00');
        $this->assertRejected('No se puede pasar', fn () => $tickets->changeStatus($this->ticket($id), $this->ivan, 'closed'));
        $this->assertRejected('equipo técnico', fn () => $tickets->changeStatus($this->ticket($id), $this->patient, 'resolved'));

        $tickets->changeStatus($this->ticket($id), $this->ivan, 'resolved');
        $tickets->changeStatus($this->ticket($id), $this->patient, 'closed');
        $this->assertRejected('está cerrada', fn () => $tickets->comment($this->ticket($id), $this->patient, 'Una cosa más', internal: false));
    }

    public function testReabrirEmpiezaUnPlazoNuevo(): void
    {
        $id = $this->open('2027-01-11 10:00', ['priority' => 'urgent']);
        $this->tickets('2027-01-11 12:00')->changeStatus($this->ticket($id), $this->ivan, 'resolved');
        $this->tickets('2027-01-13 09:00')->changeStatus($this->ticket($id), $this->patient, 'in_progress');

        self::assertNull($this->ticket($id)['resolved_at']);
        self::assertSame('2027-01-13 13:00', $this->due($id));
    }

    public function testSiDosLaQuierenSoloSeLaQuedaUno(): void
    {
        $id = $this->open('2027-01-11 10:00');
        $tickets = $this->tickets('2027-01-11 11:00');
        $tickets->take($id, $this->ivan);
        $this->assertRejected('otra persona', fn () => $tickets->take($id, $this->sara));
        self::assertSame('Iván', $this->ticket($id)['technician']);
    }

    public function testNoSePisanLosCambiosDeOtro(): void
    {
        $id = $this->open('2027-01-11 10:00');
        $tickets = $this->tickets('2027-01-11 11:00');
        $seenBySara = $this->ticket($id);
        $tickets->changeStatus($this->ticket($id), $this->ivan, 'resolved');
        $this->assertRejected('Vuelve a cargarla', fn () => $tickets->changeStatus($seenBySara, $this->sara, 'waiting'));
    }

    public function testCambiarLaPrioridadMueveElPlazoYRespetaLasPausas(): void
    {
        $id = $this->open('2027-01-11 09:00', ['priority' => 'urgent']);
        $this->tickets('2027-01-11 10:00')->changeStatus($this->ticket($id), $this->ivan, 'waiting');
        $this->tickets('2027-01-11 12:00')->changeStatus($this->ticket($id), $this->ivan, 'in_progress');
        self::assertSame('2027-01-11 15:00', $this->due($id)); // 4 h y las 2 de pausa

        $this->tickets('2027-01-11 12:30')->changePriority($this->ticket($id), $this->ivan, 'high');
        self::assertSame('2027-01-12 11:00', $this->due($id)); // 9 h y las 2 de pausa
    }

    public function testLosFiltros(): void
    {
        $laptop = $this->laptop();
        $late = $this->open('2027-01-04 09:00', ['title' => 'Impresora atascada', 'priority' => 'urgent', 'equipment_id' => $laptop]);
        $new = $this->open('2027-01-11 09:00');
        $tickets = $this->tickets('2027-01-11 10:00');
        $tickets->take($new, $this->ivan);
        $ids = fn (array $filters): array => array_column($tickets->list($this->ivan, $filters), 'id');

        self::assertSame([$late, $new], $ids([]));
        self::assertSame([$late], $ids(['status' => 'overdue']));
        self::assertSame([$late], $ids(['technician' => 'none']));
        self::assertSame([$new], $ids(['technician' => (string) $this->ivan->id]));
        self::assertSame([$late], $ids(['text' => 'abc123']));
        self::assertSame([$new], $ids(['text' => "#$new"]));
        self::assertSame([], $ids(['text' => "' OR 1=1 --"]));
        self::assertSame([], $ids(['customer' => $this->school]));
    }

    private function tickets(string $when): Tickets
    {
        return new Tickets($this->db, $this->on($when));
    }

    /** @return array<string, mixed> */
    private function ticket(int $id, ?User $user = null): array
    {
        return (new Tickets($this->db))->find($id, $user ?? $this->ivan) ?? self::fail('No existe');
    }

    private function due(int $id): string
    {
        return Database::local($this->ticket($id)['due_at'])->format('Y-m-d H:i');
    }
}
