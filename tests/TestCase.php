<?php

declare(strict_types=1);

namespace Tests;

use App\Auth;
use App\Config;
use App\Database;
use App\Domain\DomainError;
use App\Domain\Tickets;
use App\Domain\User;
use DateTimeImmutable;

/** Cada test trabaja dentro de una transacción que se deshace al acabar. */
abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    protected const PASSWORD = 'una clave larga';

    protected Database $db;
    protected int $clinic;
    protected int $school;
    protected User $manager;
    protected User $ivan;
    protected User $sara;
    protected User $patient;

    private static ?Database $shared = null;
    private static ?string $hash = null;

    protected function setUp(): void
    {
        $this->db = self::$shared ??= new Database(Config::fromEnvironment());
        self::$hash ??= Auth::hash(self::PASSWORD);
        $this->db->pdo->beginTransaction();
        $this->clinic = $this->db->insert('customers', ['name' => 'Clínica']);
        $this->school = $this->db->insert('customers', ['name' => 'Colegio']);
        $this->manager = $this->user('Nuria', 'manager');
        $this->ivan = $this->user('Iván', 'technician');
        $this->sara = $this->user('Sara', 'technician');
        $this->patient = $this->user('Amparo', 'customer', $this->clinic);
    }

    protected function tearDown(): void
    {
        $this->db->pdo->rollBack();
    }

    protected function user(string $name, string $role, ?int $customer = null): User
    {
        $email = mb_strtolower($name) . '@test.example';
        $id = $this->db->insert('users', ['name' => $name, 'email' => $email, 'password_hash' => self::$hash, 'role' => $role, 'customer_id' => $customer]);

        return new User($id, $name, $role, $customer);
    }

    protected function laptop(?int $customer = null, string $serial = 'ABC123', string $status = 'stock'): int
    {
        return $this->db->insert('equipment', [
            'customer_id' => $customer ?? $this->clinic, 'kind' => 'laptop', 'brand' => 'Lenovo', 'model' => 'E14', 'serial' => $serial, 'status' => $status,
        ]);
    }

    protected function on(string $when): DateTimeImmutable
    {
        return new DateTimeImmutable($when);
    }

    /** @param array<string, mixed> $data */
    protected function open(string $when, array $data = [], ?User $by = null): int
    {
        return (new Tickets($this->db, $this->on($when)))->open($by ?? $this->patient, $data + [
            'customer_id' => $this->clinic, 'equipment_id' => null, 'title' => 'No arranca', 'description' => 'Pantalla en negro', 'priority' => 'normal',
        ]);
    }

    protected function assertRejected(string $message, callable $action): void
    {
        try {
            $action();
        } catch (DomainError $error) {
            self::assertStringContainsString($message, $error->getMessage());

            return;
        }
        self::fail("Se esperaba el error «{$message}»");
    }
}
