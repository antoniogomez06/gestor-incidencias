<?php

declare(strict_types=1);

namespace Tests;

use App\Config;
use App\Domain\User;
use App\Http\Request;
use App\Http\Response;
use App\Http\Session;
use App\Kernel;

/** Peticiones completas, como si llegaran de un navegador, pero sin levantar un servidor. */
final class WebTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    public function testEntrar(): void
    {
        self::assertSame('/entrar', $this->get('/incidencias')->headers['Location']);
        $this->post('/entrar', ['email' => 'IVÁN@test.example', 'password' => self::PASSWORD]);
        self::assertSame($this->ivan->id, $this->session['user']);
        self::assertStringContainsString('Iván', $this->get('/incidencias')->body);
    }

    public function testDemasiadosIntentos(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/entrar', ['email' => 'sara@test.example', 'password' => 'mal']);
        }
        self::assertStringContainsString('no son correctos', $this->session['flash']['text']);
        $this->post('/entrar', ['email' => 'sara@test.example', 'password' => self::PASSWORD]);
        self::assertStringContainsString('Demasiados intentos', $this->session['flash']['text']);
        self::assertArrayNotHasKey('user', $this->session);
    }

    public function testSiDesactivanAAlguienDejaDeEntrarAlMomento(): void
    {
        $this->as($this->ivan);
        self::assertSame(200, $this->get('/equipos')->status);
        $this->db->run('UPDATE users SET active = FALSE WHERE id = ?', [$this->ivan->id]);
        self::assertSame('/entrar', $this->get('/equipos')->headers['Location']);
    }

    public function testUnFormularioDeOtraWebNoVale(): void
    {
        $this->as($this->ivan);
        $response = $this->handle(new Request('POST', '/incidencias', body: ['titulo' => 'x', 'csrf' => 'inventado']));
        self::assertSame(403, $response->status);
    }

    public function testCadaPapelVeLoSuyo(): void
    {
        $pages = ['/incidencias' => [200, 200, 200], '/equipos/nuevo' => [200, 200, 403], '/informes' => [200, 403, 403], '/clientes' => [200, 403, 403]];
        foreach ($pages as $path => $expected) {
            foreach ([$this->manager, $this->ivan, $this->patient] as $i => $user) {
                $this->as($user);
                self::assertSame($expected[$i], $this->get($path)->status, "{$user->name} en $path");
            }
        }
    }

    public function testLoQueEscribeUnUsuarioNoSeEjecuta(): void
    {
        $this->as($this->patient);
        $created = $this->post('/incidencias', ['titulo' => '<script>alert(1)</script>', 'descripcion' => '"><img src=x>']);
        $page = $this->get($created->headers['Location'])->body;
        self::assertStringNotContainsString('<script>alert', $page);
        self::assertStringNotContainsString('<img', $page);
        self::assertStringContainsString('&lt;script&gt;alert(1)', $page);
    }

    public function testUnClienteNoLlegaALoDeOtroCambiandoLaDireccion(): void
    {
        $ticket = $this->open('2027-01-11 10:00', ['customer_id' => $this->school], $this->ivan);
        $laptop = $this->laptop($this->school);
        $this->as($this->patient);
        self::assertSame(404, $this->get("/incidencias/$ticket")->status);
        self::assertSame(404, $this->get("/equipos/$laptop")->status);
        $this->post("/incidencias/$ticket/comentarios", ['texto' => 'Hola']);
        self::assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM ticket_events'));
    }

    public function testElCsvSeAbreBienYSinFormulas(): void
    {
        $this->open('2027-01-11 10:00', ['title' => '=HYPERLINK("http://malo.example")']);
        $this->as($this->manager);
        $csv = $this->get('/informes/incidencias.csv');
        self::assertStringStartsWith("\u{FEFF}Número;Cliente;Título", $csv->body);
        self::assertStringContainsString("'=HYPERLINK", $csv->body);
        self::assertStringContainsString('11 ene 2027, 10:00', $csv->body);
    }

    public function testInventario(): void
    {
        $this->as($this->manager);
        $this->post("/clientes/{$this->clinic}/clave", []);
        preg_match('/[0-9a-f]{48}$/', $this->session['flash']['text'], $match);
        $laptop = ['tipo' => 'laptop', 'marca' => 'Dell', 'modelo' => 'Latitude', 'serie' => 'sn-9', 'nombre' => 'PC-1', 'ram_gb' => 15.8, 'disco_gb' => 476];

        self::assertSame(401, $this->report($laptop, 'inventada')->status);
        self::assertSame(422, $this->report(['serie' => ''] + $laptop, $match[0])->status);
        $first = json_decode($this->report($laptop, $match[0])->body, true)['equipo'];
        $again = json_decode($this->report(['nombre' => 'PC-2'] + $laptop, $match[0])->body, true)['equipo'];

        self::assertSame($first, $again);
        $row = $this->db->one('SELECT * FROM equipment WHERE id = ?', [$first]);
        self::assertSame([$this->clinic, 'SN-9', 'PC-2', 16], [$row['customer_id'], $row['serial'], $row['hostname'], $row['ram_gb']]);
    }

    public function testPaginasQueNoExisten(): void
    {
        $this->as($this->ivan);
        self::assertSame(404, $this->get('/nada')->status);
        self::assertSame(404, $this->get('/incidencias/999999')->status);
        self::assertSame(404, $this->get('/incidencias/1; DROP TABLE users')->status);
    }

    private function as(User $user): void
    {
        $this->session = ['user' => $user->id];
    }

    private function get(string $path): Response
    {
        return $this->handle(new Request('GET', $path));
    }

    /** @param array<string, string> $body */
    private function post(string $path, array $body): Response
    {
        $this->session['csrf'] = 'valida';

        return $this->handle(new Request('POST', $path, body: $body + ['csrf' => 'valida']));
    }

    /** @param array<string, mixed> $data */
    private function report(array $data, string $token): Response
    {
        return $this->handle(new Request('POST', '/api/inventario', raw: json_encode($data), bearer: $token));
    }

    private function handle(Request $request): Response
    {
        return (new Kernel(Config::fromEnvironment(), $this->db, $this->on('2027-01-11 12:00')))->handle($request, Session::fake($this->session));
    }
}
