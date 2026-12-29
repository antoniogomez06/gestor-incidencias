<?php

declare(strict_types=1);

namespace Tests;

use App\Domain\ErpNext;

final class ErpNextTest extends TestCase
{
    private const URL = 'http://127.0.0.1:18099';

    /** @var resource */
    private static $server;

    public static function setUpBeforeClass(): void
    {
        self::$server = proc_open([PHP_BINARY, '-S', '127.0.0.1:18099', __DIR__ . '/erp-falso.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', 18099); $i++) {
            usleep(50_000);
        }
    }

    public static function tearDownAfterClass(): void
    {
        proc_terminate(self::$server);
    }

    public function testImportaTodasLasPaginasYNoDuplica(): void
    {
        $erp = new ErpNext(self::URL, 'clave', 'secreto', pageSize: 2);
        self::assertSame(['created' => 5, 'updated' => 0], $erp->importCustomers($this->db));
        self::assertNull($this->db->value("SELECT tax_id FROM customers WHERE erp_id = 'CLI-2'"));

        $this->db->run("UPDATE customers SET name = 'Nombre viejo' WHERE erp_id = 'CLI-3'");
        self::assertSame(['created' => 0, 'updated' => 1], $erp->importCustomers($this->db));
        self::assertSame('Cliente 3', $this->db->value("SELECT name FROM customers WHERE erp_id = 'CLI-3'"));
    }

    public function testExplicaQueHaFallado(): void
    {
        $this->assertRejected('no acepta la clave', fn () => (new ErpNext(self::URL, 'otra', 'x'))->importCustomers($this->db));
        $this->assertRejected('No se ha podido conectar', fn () => (new ErpNext('http://127.0.0.1:1', 'clave', 'secreto'))->importCustomers($this->db));
        $this->assertRejected('Falta configurar', fn () => (new ErpNext('', '', ''))->importCustomers($this->db));
    }
}
