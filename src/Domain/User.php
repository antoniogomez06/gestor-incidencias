<?php

declare(strict_types=1);

namespace App\Domain;

final readonly class User
{
    public function __construct(
        public int $id,
        public string $name,
        public string $role,
        public ?int $customerId,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self((int) $row['id'], $row['name'], $row['role'], $row['customer_id'] === null ? null : (int) $row['customer_id']);
    }

    public function isStaff(): bool
    {
        return $this->role !== 'customer';
    }

    public function isManager(): bool
    {
        return $this->role === 'manager';
    }
}
