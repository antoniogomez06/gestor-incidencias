<?php

declare(strict_types=1);

namespace App\Web;

use App\Context;
use App\Domain\DomainError;
use App\Domain\Equipment;
use App\Http\Response;

/** Recibe lo que manda scripts/Inventario.ps1 desde cada ordenador. */
final readonly class InventoryApi
{
    public function __construct(private Context $page)
    {
    }

    public function store(): Response
    {
        $db = $this->page->db;
        $hash = hash('sha256', $this->page->request->bearer ?? '');
        $token = $db->one('SELECT id, customer_id FROM api_tokens WHERE token_hash = ?', [$hash]);
        if ($token === null) {
            return Response::json(['error' => 'La clave no es válida'], 401);
        }

        $json = json_decode($this->page->request->raw, true);
        if (!is_array($json)) {
            throw new DomainError('El cuerpo tiene que ser JSON');
        }
        $data = [
            'kind' => $this->text($json, 'tipo', 10),
            'brand' => $this->text($json, 'marca', 60),
            'model' => $this->text($json, 'modelo', 80),
            'serial' => mb_strtoupper($this->text($json, 'serie', 80)),
            'hostname' => $this->text($json, 'nombre', 80) ?: null,
            'os' => $this->text($json, 'sistema', 100) ?: null,
            'cpu' => $this->text($json, 'procesador', 100) ?: null,
            'ram_gb' => $this->number($json, 'ram_gb', 65535),
            'disk_gb' => $this->number($json, 'disco_gb', 10_000_000),
        ];
        if (!isset(Equipment::KINDS[$data['kind']])) {
            throw new DomainError('El tipo de equipo no es válido');
        }
        foreach (['marca' => 'brand', 'modelo' => 'model', 'serie' => 'serial'] as $name => $key) {
            if ($data[$key] === '') {
                throw new DomainError("Falta el campo $name");
            }
        }

        $id = $db->transaction(function () use ($db, $token, $data): int {
            $db->run('UPDATE api_tokens SET used_at = ? WHERE id = ?', [$this->page->now, $token['id']]);

            return (new Equipment($db))->report($token['customer_id'], $data, $this->page->now);
        });

        return Response::json(['equipo' => $id]);
    }

    /** @param array<mixed> $json */
    private function text(array $json, string $name, int $max): string
    {
        $value = $json[$name] ?? '';

        return is_string($value) ? mb_substr(trim($value), 0, $max) : '';
    }

    /** @param array<mixed> $json */
    private function number(array $json, string $name, int $max): ?int
    {
        $value = $json[$name] ?? null;

        return is_numeric($value) && $value >= 0 && $value <= $max ? (int) round((float) $value) : null;
    }
}
