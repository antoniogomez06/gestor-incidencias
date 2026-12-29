<?php

declare(strict_types=1);

namespace App;

use App\Domain\BusinessHours;
use App\Domain\Tickets;
use DateTimeImmutable;

/** Un año de trabajo inventado. Con la misma semilla salen siempre los mismos datos. */
final readonly class Demo
{
    private const CUSTOMERS = [
        ['Clínica Dental Benacantil', 'B00000001', 'Alicante', 'recepcion@benacantil.example', '600 000 001', 12],
        ['Transportes Hermanos Picó', 'B00000002', 'San Vicente del Raspeig', 'oficina@pico.example', '600 000 002', 16],
        ['Gestoría Rambla', 'B00000003', 'Alicante', 'admin@rambla.example', '600 000 003', 9],
        ['Calzados Vinalopó', 'A00000004', 'Elche', 'sistemas@vinalopo.example', '600 000 004', 21],
        ['Colegio La Huerta', 'G00000005', 'Mutxamel', 'secretaria@lahuerta.example', '600 000 005', 18],
    ];

    private const MODELS = [
        'desktop' => [['HP', 'ProDesk 400 G9'], ['Dell', 'OptiPlex 7010'], ['Lenovo', 'ThinkCentre M70q']],
        'laptop' => [['Lenovo', 'ThinkPad E14'], ['HP', 'ProBook 450 G10'], ['Dell', 'Latitude 5440']],
        'server' => [['Dell', 'PowerEdge T350'], ['HPE', 'ProLiant ML30']],
        'printer' => [['Brother', 'HL-L6400DW'], ['HP', 'LaserJet Pro M404'], ['Kyocera', 'ECOSYS M2540']],
        'network' => [['Ubiquiti', 'UniFi U6 Pro'], ['TP-Link', 'TL-SG2428P'], ['MikroTik', 'hEX S']],
    ];

    private const PEOPLE = [
        'Amparo Giner', 'Vicent Lledó', 'Rosa Alemany', 'Toni Beltrán', 'Noelia Cerdá', 'Ximo Devesa', 'Pilar Esteve', 'Sergi Ferri',
        'Lorena Gomis', 'Rafa Herrero', 'Inma Ivorra', 'Jordi Llorca', 'Marga Mira', 'Pablo Navarro', 'Olga Oliver', 'Quique Pastor',
        'Raquel Ramos', 'Salva Sempere', 'Teresa Torregrosa', 'Ulises Vidal', 'Vero Zaragoza', 'Andrés Bernabeu', 'Bea Candela', 'César Domenech',
    ];

    /** Tipo de equipo, título, qué cuenta el cliente y cómo se arregló. */
    private const PROBLEMS = [
        ['desktop', 'No arranca', 'Le doy al botón, se encienden las luces y se queda la pantalla en negro.', 'Módulo de memoria mal asentado. Lo he limpiado y vuelto a colocar.'],
        ['desktop', 'Va muy lento desde ayer', 'Tarda un buen rato en abrir cualquier programa.', 'El disco estaba al 98 %. He vaciado temporales y movido las copias viejas al servidor.'],
        ['desktop', 'No se ve la carpeta compartida', 'Dice que no se puede acceder a la unidad Z.', 'La contraseña guardada había caducado. Unidad conectada de nuevo.'],
        ['laptop', 'La batería dura una hora', 'Antes aguantaba toda la mañana.', 'Batería al 41 % de su capacidad. Cambiada.'],
        ['laptop', 'Se corta la videollamada', 'Me oyen a trozos cuando estoy en la sala de reuniones.', 'Estaba enganchado a la wifi de 2,4 GHz. Pasado a 5 GHz y actualizado el controlador.'],
        ['laptop', 'Pantallazo azul al conectar el monitor', 'Pasa casi siempre que lo pongo en la base.', 'Actualizados la base y el controlador de vídeo. Dos días sin repetirse.'],
        ['laptop', 'He tirado café en el teclado', 'Lo he apagado y puesto boca abajo.', 'Teclado cambiado. La placa no llegó a mojarse.'],
        ['printer', 'Se atasca el papel', 'En la bandeja 2, cada pocas hojas.', 'Rodillo de arrastre gastado. Cambiado.'],
        ['printer', 'Salen rayas negras', 'En todas las hojas, por el lado derecho.', 'Tambor al final de su vida. Puesto uno nuevo.'],
        ['printer', 'Nadie puede imprimir', 'Los trabajos se quedan en la cola.', 'Había cambiado de dirección. Le he puesto una fija.'],
        ['server', 'Aviso de copia de seguridad fallida', 'Ha llegado un correo de la copia de esta noche.', 'El disco de copias estaba lleno. Ajustada la retención a 30 días.'],
        ['server', 'El programa de gestión no abre', 'A nadie de la oficina.', 'El servicio de la base de datos estaba parado tras una actualización. Arrancado y puesto en automático.'],
        ['network', 'No hay internet en la planta de arriba', 'Abajo sí funciona.', 'El punto de acceso se había quedado colgado. Actualizado el firmware.'],
        ['network', 'La wifi va a tirones', 'Sobre todo por la tarde.', 'Coincidía de canal con el vecino. Cambiado.'],
        [null, 'Cuenta nueva para una compañera', 'Empieza el lunes. Necesita correo y acceso a la carpeta de clientes.', 'Cuenta creada y probada con ella.'],
        [null, 'He olvidado la contraseña del correo', 'Me sale que está bloqueada.', 'Desbloqueada. Ha puesto una nueva delante de mí.'],
        [null, 'Me ha llegado un correo raro', 'Dice que es del banco y pide que entre en un enlace. No lo he abierto.', 'Era un engaño. Bloqueado el remitente para todos.'],
    ];

    public function __construct(private Database $db, private DateTimeImmutable $now)
    {
    }

    public function fill(): void
    {
        mt_srand(2026);
        $this->db->transaction(function (): void {
            $year = (int) $this->now->format('Y');
            foreach ([$year - 1, $year, $year + 1] as $y) {
                foreach (['01-01' => 'Año Nuevo', '01-06' => 'Reyes', '05-01' => 'Día del Trabajo', '08-15' => 'Asunción', '10-12' => 'Fiesta Nacional', '12-08' => 'Inmaculada', '12-25' => 'Navidad'] as $day => $name) {
                    $this->db->insert('holidays', ['day' => "$y-$day", 'name' => $name]);
                }
            }
            $hash = Auth::hash('demo');
            $user = fn (string $name, string $email, string $role, ?int $customer = null): int => $this->db->insert('users', [
                'name' => $name, 'email' => $email, 'password_hash' => $hash, 'role' => $role, 'customer_id' => $customer,
            ]);
            $user('Nuria Climent', 'responsable@demo.example', 'manager');
            $technicians = [$user('Iván Roca', 'tecnico@demo.example', 'technician'), $user('Sara Pomares', 'sara@demo.example', 'technician'), $user('Hugo Mollá', 'hugo@demo.example', 'technician')];

            foreach (self::CUSTOMERS as $i => [$name, $tax, $city, $email, $phone, $count]) {
                $customer = $this->db->insert('customers', ['name' => $name, 'tax_id' => $tax, 'city' => $city, 'email' => $email, 'phone' => $phone]);
                $contact = $user(self::PEOPLE[$i], $i === 0 ? 'cliente@demo.example' : $email, 'customer', $customer);
                $this->tickets($customer, $contact, $this->equipment($customer, $count), $technicians, $count * 4);
            }
        });
    }

    /** @return array<string, list<int>> */
    private function equipment(int $customer, int $count): array
    {
        $byKind = [];
        $plan = [...array_fill(0, intdiv($count, 2), 'desktop'), ...array_fill(0, intdiv($count, 3), 'laptop'), 'server', 'printer', 'network', 'network'];
        foreach ($plan as $n => $kind) {
            [$brand, $model] = $this->pick(self::MODELS[$kind]);
            $bought = $this->now->modify('-' . mt_rand(60, 1500) . ' days');
            $personal = in_array($kind, ['desktop', 'laptop'], true);
            $status = match (true) { !$personal => 'in_use', $n % 9 === 7 => 'stock', $n % 11 === 9 => 'repair', default => 'in_use' };
            $id = $this->db->insert('equipment', [
                'customer_id' => $customer, 'kind' => $kind, 'brand' => $brand, 'model' => $model,
                'serial' => strtoupper(substr(hash('sha256', "$customer-$n"), 0, 10)), 'status' => $status,
                'hostname' => $personal ? sprintf('PC-%02d%02d', $customer, $n + 1) : null,
                'os' => match ($kind) { 'desktop', 'laptop' => 'Windows 11 Pro', 'server' => 'Windows Server 2022', default => null },
                'cpu' => $personal ? $this->pick(['Intel Core i5-13500', 'Intel Core i5-1335U', 'AMD Ryzen 5 7530U']) : null,
                'ram_gb' => $personal ? $this->pick([8, 16, 16, 32]) : ($kind === 'server' ? 64 : null),
                'disk_gb' => $personal ? $this->pick([256, 512, 512]) : ($kind === 'server' ? 4000 : null),
                'purchased_on' => $bought->format('Y-m-d'), 'warranty_until' => $bought->modify('+3 years')->format('Y-m-d'),
                'seen_at' => $personal && $status === 'in_use' ? $this->now->modify('-' . mt_rand(1, 70) . ' hours') : null,
            ]);
            $byKind[$kind][] = $id;
            if ($personal) {
                $this->hands($id, $bought, $status === 'in_use');
            }
        }

        return $byKind;
    }

    private function hands(int $equipment, DateTimeImmutable $from, bool $open): void
    {
        $start = $from->modify('+' . mt_rand(1, 15) . ' days');
        $middle = $start->modify('+' . mt_rand(20, 400) . ' days');
        if ($middle < $this->now->modify('-10 days')) {
            $this->db->insert('assignments', ['equipment_id' => $equipment, 'person' => $this->pick(self::PEOPLE), 'starts_on' => $start->format('Y-m-d'), 'ends_on' => $middle->format('Y-m-d')]);
            $start = $middle->modify('+3 days');
        }
        if ($open) {
            $this->db->insert('assignments', ['equipment_id' => $equipment, 'person' => $this->pick(self::PEOPLE), 'starts_on' => min($start, $this->now)->format('Y-m-d')]);
        }
    }

    /**
     * @param array<string, list<int>> $equipment
     * @param list<int> $technicians
     */
    private function tickets(int $customer, int $contact, array $equipment, array $technicians, int $count): void
    {
        $hours = new BusinessHours(array_column($this->db->all('SELECT day FROM holidays'), 'day'));
        for ($i = 0; $i < $count; $i++) {
            // Las últimas de cada cliente son de estos días y siguen abiertas.
            $recent = $i >= $count - max(3, intdiv($count, 12));
            $created = $hours->add($this->now->modify('-' . ($recent ? mt_rand(1, 60) : mt_rand(100, 8600)) . ' hours'), mt_rand(0, 300));
            $created = min($created, $this->now->modify('-20 minutes'));
            [$kind, $title, $says, $fix] = $this->pick(self::PROBLEMS);
            $candidates = $equipment[$kind ?? ''] ?? [];
            // Unos pocos equipos acumulan más averías que el resto, como en la vida real.
            $item = $candidates === [] ? null : $candidates[mt_rand(1, 3) === 1 ? 0 : array_rand($candidates)];
            $priority = $kind === 'server' ? $this->pick(['urgent', 'high']) : $this->pick(['low', 'normal', 'normal', 'normal', 'high']);
            $minutes = Tickets::HOURS[$priority] * 60;
            $row = [
                'customer_id' => $customer, 'equipment_id' => $item, 'title' => $title, 'description' => $says, 'priority' => $priority,
                'created_by' => $contact, 'created_at' => $created, 'due_at' => $hours->add($created, $minutes),
            ];
            $technician = $this->pick($technicians);
            if ($recent) {
                $status = $this->pick(['new', 'new', 'in_progress', 'in_progress', 'waiting']);
                $id = $this->db->insert('tickets', [
                    ...$row, 'status' => $status, 'assigned_to' => $status === 'new' ? null : $technician,
                    'waiting_since' => $status === 'waiting' ? $this->now->modify('-3 hours') : null,
                ]);
                if ($status !== 'new') {
                    $this->event($id, $technician, 'status', 'in_progress', min($created->modify('+15 minutes'), $this->now));
                }
                if ($status === 'waiting') {
                    $this->event($id, $technician, 'comment', '¿Me puedes decir si le pasa también a algún compañero?', $this->now->modify('-3 hours'));
                    $this->event($id, $technician, 'status', 'waiting', $this->now->modify('-3 hours'));
                }
                continue;
            }
            $resolved = min($hours->add($created, (int) ($minutes * mt_rand(10, 115) / 100)), $this->now->modify('-1 hour'));
            $id = $this->db->insert('tickets', [...$row, 'status' => 'closed', 'assigned_to' => $technician, 'resolved_at' => $resolved]);
            $this->event($id, $technician, 'status', 'in_progress', $created->modify('+10 minutes'));
            $this->event($id, $technician, 'comment', $fix, $resolved);
            $this->event($id, $technician, 'status', 'resolved', $resolved);
            $this->event($id, $contact, 'status', 'closed', min($resolved->modify('+1 day'), $this->now));
        }
    }

    private function event(int $ticket, int $user, string $kind, string $body, DateTimeImmutable $at): void
    {
        $this->db->insert('ticket_events', ['ticket_id' => $ticket, 'user_id' => $user, 'kind' => $kind, 'body' => $body, 'created_at' => $at]);
    }

    /**
     * @template T
     * @param array<int, T> $options
     * @return T
     */
    private function pick(array $options): mixed
    {
        return $options[mt_rand(0, count($options) - 1)];
    }
}
