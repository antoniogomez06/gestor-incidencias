<?php

declare(strict_types=1);

namespace App;

use App\Domain\DomainError;
use App\Domain\User;
use App\Http\Request;
use App\Http\Response;
use App\Http\Session;
use App\Web\AdminPages;
use App\Web\EquipmentPages;
use App\Web\InventoryApi;
use App\Web\SessionPages;
use App\Web\TicketPages;
use DateTimeImmutable;

/** Recibe la petición, comprueba quién es y se la pasa a la página que toca. */
final readonly class Kernel
{
    /** Quién puede entrar: "todos" incluye a quien no ha iniciado sesión. */
    private const ROUTES = [
        ['GET', '/', 'usuario', [TicketPages::class, 'home']],
        ['GET', '/entrar', 'todos', [SessionPages::class, 'form']],
        ['POST', '/entrar', 'todos', [SessionPages::class, 'logIn']],
        ['POST', '/salir', 'usuario', [SessionPages::class, 'logOut']],

        ['GET', '/incidencias', 'usuario', [TicketPages::class, 'index']],
        ['POST', '/incidencias', 'usuario', [TicketPages::class, 'create']],
        ['GET', '/incidencias/nueva', 'usuario', [TicketPages::class, 'form']],
        ['GET', '/incidencias/{id}', 'usuario', [TicketPages::class, 'show']],
        ['POST', '/incidencias/{id}/comentarios', 'usuario', [TicketPages::class, 'comment']],
        ['POST', '/incidencias/{id}/estado', 'usuario', [TicketPages::class, 'status']],
        ['POST', '/incidencias/{id}/asumir', 'técnico', [TicketPages::class, 'take']],
        ['POST', '/incidencias/{id}/asignar', 'técnico', [TicketPages::class, 'assign']],
        ['POST', '/incidencias/{id}/prioridad', 'técnico', [TicketPages::class, 'priority']],

        ['GET', '/equipos', 'usuario', [EquipmentPages::class, 'index']],
        ['POST', '/equipos', 'técnico', [EquipmentPages::class, 'create']],
        ['GET', '/equipos/nuevo', 'técnico', [EquipmentPages::class, 'form']],
        ['GET', '/equipos/{id}', 'usuario', [EquipmentPages::class, 'show']],
        ['GET', '/equipos/{id}/editar', 'técnico', [EquipmentPages::class, 'form']],
        ['POST', '/equipos/{id}', 'técnico', [EquipmentPages::class, 'update']],
        ['POST', '/equipos/{id}/entregar', 'técnico', [EquipmentPages::class, 'handOver']],
        ['POST', '/equipos/{id}/devolver', 'técnico', [EquipmentPages::class, 'takeBack']],

        ['GET', '/informes', 'responsable', [AdminPages::class, 'reports']],
        ['GET', '/informes/incidencias.csv', 'responsable', [AdminPages::class, 'ticketsCsv']],
        ['GET', '/clientes', 'responsable', [AdminPages::class, 'customers']],
        ['POST', '/clientes/importar', 'responsable', [AdminPages::class, 'import']],
        ['POST', '/clientes/{id}/clave', 'responsable', [AdminPages::class, 'token']],

        ['POST', '/api/inventario', 'api', [InventoryApi::class, 'store']],
    ];

    public function __construct(private Config $config, private Database $db, private ?DateTimeImmutable $now = null)
    {
    }

    public function handle(Request $request, Session $session): Response
    {
        $now = $this->now ?? new DateTimeImmutable();
        $user = (new Auth($this->db, $now))->user($session->userId());
        $page = new Context($this->config, $this->db, $request, $session, $user, $now);

        $route = $this->match($request);
        if ($route === null) {
            return $page->error(404, 'Esa página no existe');
        }
        [$access, [$class, $method], $id] = $route;
        if ($access !== 'api') {
            if ($request->method === 'POST' && !$session->isValidCsrf($request->text('csrf', 100))) {
                return $page->error(403, 'La página había caducado. Vuelve atrás, recárgala y repite');
            }
            if ($user === null && $access !== 'todos') {
                return Response::redirect('/entrar');
            }
            if (!self::allows($access, $user)) {
                return $page->error(403, 'No tienes permiso para ver esto');
            }
        }

        try {
            return (new $class($page))->$method($id);
        } catch (DomainError $error) {
            return $access === 'api'
                ? Response::json(['error' => $error->getMessage()], 422)
                : $page->back($error->getMessage(), error: true);
        }
    }

    private static function allows(string $access, ?User $user): bool
    {
        return match ($access) {
            'técnico' => $user?->isStaff() ?? false,
            'responsable' => $user?->isManager() ?? false,
            default => true,
        };
    }

    /** @return array{string, array{class-string, string}, int}|null */
    private function match(Request $request): ?array
    {
        foreach (self::ROUTES as [$method, $path, $access, $handler]) {
            $pattern = '#^' . str_replace('{id}', '(\d{1,9})', $path) . '$#';
            if ($method === $request->method && preg_match($pattern, $request->path, $match)) {
                return [$access, $handler, (int) ($match[1] ?? 0)];
            }
        }

        return null;
    }
}
