<?php

declare(strict_types=1);

namespace App\Domain;

use App\Database;

/** Trae los clientes de ERPNext con su API REST, para no tener que darlos de alta dos veces. */
final readonly class ErpNext
{
    public function __construct(private string $url, private string $key, private string $secret, private int $pageSize = 100)
    {
    }

    /** @return array{created: int, updated: int} */
    public function importCustomers(Database $db): array
    {
        $count = ['created' => 0, 'updated' => 0];
        $db->transaction(function () use ($db, &$count): void {
            foreach ($this->customers() as $row) {
                $affected = $db->run(
                    <<<'SQL'
                        INSERT INTO customers (erp_id, name, tax_id, email, phone) VALUES (?, ?, ?, ?, ?) AS new
                        ON DUPLICATE KEY UPDATE name = new.name, tax_id = new.tax_id, email = new.email, phone = new.phone
                        SQL,
                    [$row['name'], $row['customer_name'], $row['tax_id'] ?: null, $row['email_id'] ?: null, $row['mobile_no'] ?: null],
                )->rowCount();
                // MySQL cuenta 1 si es nueva, 2 si ha cambiado y 0 si ya estaba igual.
                $count['created'] += $affected === 1 ? 1 : 0;
                $count['updated'] += $affected === 2 ? 1 : 0;
            }
        });

        return $count;
    }

    /** @return iterable<array<string, ?string>> */
    private function customers(): iterable
    {
        for ($start = 0; ; $start += $this->pageSize) {
            $rows = $this->get('/api/resource/Customer', [
                'fields' => json_encode(['name', 'customer_name', 'tax_id', 'email_id', 'mobile_no']),
                'filters' => json_encode([['disabled', '=', 0]]),
                'order_by' => 'name asc',
                'limit_start' => $start,
                'limit_page_length' => $this->pageSize,
            ]);
            yield from $rows;
            if (count($rows) < $this->pageSize) {
                return;
            }
        }
    }

    /**
     * @param array<string, mixed> $query
     * @return list<array<string, ?string>>
     */
    private function get(string $path, array $query): array
    {
        if ($this->url === '') {
            throw new DomainError('Falta configurar la dirección de ERPNext');
        }
        $curl = curl_init($this->url . $path . '?' . http_build_query($query));
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => ["Authorization: token {$this->key}:{$this->secret}", 'Accept: application/json'],
        ]);
        $body = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($body === false) {
            throw new DomainError('No se ha podido conectar con ERPNext');
        }
        if ($status === 401 || $status === 403) {
            throw new DomainError('ERPNext no acepta la clave, o ese usuario no puede leer clientes');
        }
        $json = json_decode((string) $body, true);
        if ($status !== 200 || !is_array($json['data'] ?? null)) {
            throw new DomainError("ERPNext ha respondido algo inesperado (código $status)");
        }

        return $json['data'];
    }
}
